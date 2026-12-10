<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class ServicioRespaldo
{
    /**
     * Crea un respaldo comprimido (.zip) con el volcado de MySQL y los comprobantes vigentes.
     *
     * @return array{path: string, size_bytes: int, files_included: int, pruned: int}
     */
    public function crearRespaldo(?string $directorioDestino = null, ?int $diasRetencion = null): array
    {
        if (config('database.default') !== 'mysql') {
            throw new RuntimeException('El respaldo automático está diseñado para conexiones MySQL.');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión Zip de PHP es necesaria para empaquetar el respaldo.');
        }

        $directorio = $this->resolverDirectorio($directorioDestino);
        if (! is_dir($directorio) && ! mkdir($directorio, 0750, true) && ! is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear la carpeta de respaldos: '.$directorio);
        }

        $connection = config('database.connections.mysql');
        $database = (string) ($connection['database'] ?? '');
        $host = (string) ($connection['host'] ?? '127.0.0.1');
        $port = (string) ($connection['port'] ?? '3307');
        $username = (string) ($connection['username'] ?? '');
        $password = (string) ($connection['password'] ?? '');

        if ($database === '' || $username === '') {
            throw new RuntimeException('Faltan DB_DATABASE o DB_USERNAME en la configuración de base de datos.');
        }

        $ejecutable = $this->localizarMysqldump();
        $stamp = now()->format('Y-m-d_His');
        $token = bin2hex(random_bytes(8));
        $tempDir = storage_path('app/private');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0750, true);
        }

        $cnfPath = $tempDir.DIRECTORY_SEPARATOR.'.mysqldump-'.$token.'.cnf';
        $sqlPath = $directorio.DIRECTORY_SEPARATOR.'.respaldo-'.$token.'.sql';
        $zipPath = $directorio.DIRECTORY_SEPARATOR.'respaldo-condominio-'.$stamp.'.zip';

        try {
            $escapedPassword = str_replace(['\\', '"'], ['\\\\', '\"'], $password);
            $cnfContents = implode(PHP_EOL, [
                '[client]',
                'host="'.$host.'"',
                'port='.$port,
                'user="'.$username.'"',
                'password="'.$escapedPassword.'"',
                '',
            ]);
            if (file_put_contents($cnfPath, $cnfContents) === false) {
                throw new RuntimeException('No fue posible preparar las credenciales temporales de respaldo.');
            }
            @chmod($cnfPath, 0600);

            $process = new Process([
                $ejecutable,
                '--defaults-extra-file='.$cnfPath,
                '--result-file='.$sqlPath,
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--no-tablespaces',
                '--default-character-set=utf8mb4',
                $database,
            ]);
            $process->setTimeout(300);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($sqlPath) || (int) filesize($sqlPath) === 0) {
                $detail = trim($process->getErrorOutput() ?: $process->getOutput());
                throw new RuntimeException('mysqldump no pudo completar el respaldo. '.$detail);
            }

            $tail = $this->leerFinalArchivo($sqlPath, 512);
            if (! str_contains($tail, 'Dump completed')) {
                throw new RuntimeException('El archivo SQL generado está incompleto.');
            }

            $archivosIncluidos = $this->comprimirRespaldo($zipPath, $sqlPath);
        } finally {
            if (is_file($cnfPath)) {
                @unlink($cnfPath);
            }
            if (is_file($sqlPath)) {
                @unlink($sqlPath);
            }
        }

        if (! is_file($zipPath) || (int) filesize($zipPath) === 0) {
            throw new RuntimeException('El archivo ZIP de respaldo no se generó correctamente.');
        }

        $days = max(1, $diasRetencion ?? (int) config('services.backups.retention_days', 30));
        $pruned = $this->depurarRespaldos($directorio, $zipPath, $days);

        return [
            'path' => $zipPath,
            'size_bytes' => (int) filesize($zipPath),
            'files_included' => $archivosIncluidos,
            'pruned' => $pruned,
        ];
    }

    public function resolverDirectorio(?string $override = null): string
    {
        $configured = $override !== null && trim($override) !== ''
            ? trim($override)
            : config('services.backups.path');

        if (is_string($configured) && trim($configured) !== '') {
            return rtrim(trim($configured), '\\/');
        }

        return storage_path('app/private/backups');
    }

    public function localizarMysqldump(): string
    {
        $configured = config('services.backups.mysqldump_binary');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $programFiles = getenv('ProgramFiles') ?: 'C:\\Program Files';
            $mysql84 = $programFiles.'\\MySQL\\MySQL Server 8.4\\bin\\mysqldump.exe';
            if (is_file($mysql84)) {
                return $mysql84;
            }

            $matches = glob($programFiles.'\\MySQL\\MySQL Server *\\bin\\mysqldump.exe') ?: [];
            if ($matches !== []) {
                rsort($matches);

                return $matches[0];
            }
        }

        return 'mysqldump';
    }

    private function comprimirRespaldo(string $zipPath, string $sqlPath): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo abrir el archivo ZIP de respaldo: '.$zipPath);
        }

        $zip->addFile($sqlPath, 'base-de-datos.sql');
        $archivosIncluidos = 0;

        foreach (['payment-proofs', 'receipts'] as $folder) {
            $sourceDir = storage_path('app/private/'.$folder);
            if (! is_dir($sourceDir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $fileInfo) {
                if (! $fileInfo instanceof \SplFileInfo || ! $fileInfo->isFile()) {
                    continue;
                }
                $fullPath = $fileInfo->getPathname();
                $relative = ltrim(substr($fullPath, strlen($sourceDir)), '\\/');
                $zip->addFile($fullPath, 'archivos/'.$folder.'/'.str_replace('\\', '/', $relative));
                $archivosIncluidos++;
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('No se pudo cerrar y escribir el archivo ZIP de respaldo.');
        }

        return $archivosIncluidos;
    }

    private function depurarRespaldos(string $directorio, string $keepPath, int $diasRetencion): int
    {
        $cutoff = now()->subDays($diasRetencion)->getTimestamp();
        $pruned = 0;

        foreach (glob($directorio.DIRECTORY_SEPARATOR.'respaldo-condominio-*.zip') ?: [] as $candidate) {
            if (realpath($candidate) === realpath($keepPath)) {
                continue;
            }
            $modified = @filemtime($candidate);
            if ($modified !== false && $modified < $cutoff && @unlink($candidate)) {
                $pruned++;
            }
        }

        return $pruned;
    }

    private function leerFinalArchivo(string $path, int $bytes): string
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }

        try {
            $size = (int) filesize($path);
            $offset = max(0, $size - $bytes);
            fseek($handle, $offset);

            return (string) fread($handle, $bytes);
        } finally {
            fclose($handle);
        }
    }
}
