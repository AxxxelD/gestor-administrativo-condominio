<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\RegistroAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;

class ServicioGmail
{
    public const SETTING_KEY = 'gmail_connection';

    public const CREDENTIALS_KEY = 'gmail_credentials';

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const USERINFO_URL = 'https://www.googleapis.com/oauth2/v3/userinfo';

    private const SEND_URL = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    private const SCOPES = 'https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/userinfo.email';

    /**
     * @return array{client_id: string, client_secret: string, source: 'database'|'env'}|null
     */
    public function credentials(): ?array
    {
        try {
            $record = Configuracion::where('clave_configuracion', self::CREDENTIALS_KEY)->first();
            $stored = $record?->valor;
            if (is_array($stored) && ! empty($stored['client_id']) && ! empty($stored['client_secret'])) {
                $clientId = trim(Crypt::decryptString((string) $stored['client_id']));
                $clientSecret = trim(Crypt::decryptString((string) $stored['client_secret']));
                if ($clientId !== '' && $clientSecret !== '') {
                    return [
                        'client_id' => $clientId,
                        'client_secret' => $clientSecret,
                        'fuente' => 'database',
                    ];
                }
            }
        } catch (\Throwable) {
            // Si la base aún no está disponible se utilizan las variables de entorno.
        }

        $clientId = config('services.gmail.client_id');
        $clientSecret = config('services.gmail.client_secret');
        if (is_string($clientId) && trim($clientId) !== '' && is_string($clientSecret) && trim($clientSecret) !== '') {
            return [
                'client_id' => trim($clientId),
                'client_secret' => trim($clientSecret),
                'fuente' => 'env',
            ];
        }

        return null;
    }

    public function saveCredentials(string $clientId, ?string $clientSecret = null): void
    {
        $cleanId = trim($clientId);
        $cleanSecret = is_string($clientSecret) ? trim($clientSecret) : '';
        if ($cleanSecret === '') {
            $existing = $this->credentials();
            $cleanSecret = $existing['client_secret'] ?? '';
        }

        if ($cleanId === '' || $cleanSecret === '') {
            throw new TransportException('Indica tanto el Client ID como el Client Secret de Google Cloud.');
        }

        DB::transaction(function () use ($cleanId, $cleanSecret): void {
            $setting = Configuracion::updateOrCreate(
                ['clave_configuracion' => self::CREDENTIALS_KEY],
                ['valor' => [
                    'client_id' => Crypt::encryptString($cleanId),
                    'client_secret' => Crypt::encryptString($cleanSecret),
                    'updated_at' => now()->toIso8601String(),
                ]],
            );
            RegistroAuditoria::record('gmail_credentials', $setting);
        });
    }

    public function tieneConfiguracion(): bool
    {
        return $this->credentials() !== null;
    }

    public function redirectUri(): string
    {
        $configured = config('services.gmail.redirect');

        return is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : route('gmail.callback');
    }

    /**
     * @return array{
     *     email: string,
     *     refresh_token: string,
     *     access_token: ?string,
     *     expires_at: ?string,
     *     connected_at: ?string,
     *     connected_by: ?int
     * }|null
     */
    public function connection(): ?array
    {
        try {
            $record = Configuracion::where('clave_configuracion', self::SETTING_KEY)->first();
        } catch (\Throwable) {
            return null;
        }

        $stored = $record?->valor;
        if (! is_array($stored) || empty($stored['email']) || empty($stored['refresh_token'])) {
            return null;
        }

        try {
            $refreshToken = Crypt::decryptString((string) $stored['refresh_token']);
            $accessToken = ! empty($stored['access_token'])
                ? Crypt::decryptString((string) $stored['access_token'])
                : null;
        } catch (DecryptException) {
            return null;
        }

        return [
            'email' => (string) $stored['email'],
            'refresh_token' => $refreshToken,
            'access_token' => $accessToken,
            'expires_at' => isset($stored['expires_at']) ? (string) $stored['expires_at'] : null,
            'connected_at' => isset($stored['connected_at']) ? (string) $stored['connected_at'] : null,
            'connected_by' => isset($stored['connected_by']) ? (int) $stored['connected_by'] : null,
        ];
    }

    public function estaConectado(): bool
    {
        return $this->tieneConfiguracion() && $this->connection() !== null;
    }

    public function correoConectado(): ?string
    {
        return $this->estaConectado() ? $this->connection()['email'] : null;
    }

    public function transporteActivo(): string
    {
        $default = (string) config('mail.default', 'log');
        if ($default === 'gmail') {
            return $this->estaConectado() ? 'gmail' : 'log';
        }
        if ($default === 'log' && $this->estaConectado()) {
            return 'gmail';
        }

        return $default;
    }

    public function usaVistaPrevia(): bool
    {
        return in_array($this->transporteActivo(), ['log', 'array'], true);
    }

    /**
     * @return array{
     *     configured: bool,
     *     connected: bool,
     *     email: ?string,
     *     connected_at: ?string,
     *     credentials_source: ?string,
     *     client_id_preview: ?string,
     *     redirect_uri: string,
     *     connect_url: string
     * }
     */
    public function status(): array
    {
        $credentials = $this->credentials();
        $configured = $credentials !== null;
        $connection = $this->connection();
        $preview = null;
        if ($credentials !== null) {
            $id = $credentials['client_id'];
            $preview = strlen($id) > 22 ? substr($id, 0, 10).'…'.substr($id, -18) : $id;
        }

        return [
            'configured' => $configured,
            'connected' => $configured && $connection !== null,
            'email' => $connection['email'] ?? null,
            'connected_at' => $connection['connected_at'] ?? null,
            'credentials_source' => $credentials['fuente'] ?? null,
            'client_id_preview' => $preview,
            'redirect_uri' => $this->redirectUri(),
            'connect_url' => route('gmail.redirect'),
        ];
    }

    public function urlAutorizacion(string $state, ?string $redirectUri = null): string
    {
        $credentials = $this->credentials();
        if ($credentials === null) {
            throw new TransportException('Faltan las credenciales OAuth de Google Cloud.');
        }

        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $credentials['client_id'],
            'redirect_uri' => $redirectUri ?? $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    public function conectarConCodigo(string $code, int $idResponsable, ?string $redirectUri = null): string
    {
        $credentials = $this->credentials();
        if ($credentials === null) {
            throw new TransportException('Configura primero el Client ID y Client Secret de Google Cloud.');
        }

        try {
            $tokenResponse = $this->client()->asForm()->acceptJson()->post(self::TOKEN_URL, [
                'client_id' => $credentials['client_id'],
                'client_secret' => $credentials['client_secret'],
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri ?? $this->redirectUri(),
            ]);
        } catch (ConnectionException $exception) {
            throw new TransportException('No fue posible conectar con Google para validar la autorización.', 0, $exception);
        }

        $accessToken = (string) ($tokenResponse->json('access_token') ?? '');
        if (! $tokenResponse->successful() || $accessToken === '') {
            throw new TransportException('Google rechazó el código de autorización. Verifica que la URL de retorno esté autorizada en Google Cloud.');
        }

        try {
            $profileResponse = $this->client()->withToken($accessToken)->acceptJson()->get(self::USERINFO_URL);
        } catch (ConnectionException $exception) {
            throw new TransportException('No fue posible verificar la dirección de Gmail autorizada.', 0, $exception);
        }

        $email = strtolower(trim((string) ($profileResponse->json('email') ?? '')));
        if (! $profileResponse->successful() || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new TransportException('Google no devolvió una dirección de correo válida para esta cuenta.');
        }

        $anterior = $this->connection();
        $refreshToken = (string) ($tokenResponse->json('refresh_token') ?? '');
        if ($refreshToken === '' && $anterior !== null && strtolower($anterior['email']) === $email) {
            $refreshToken = $anterior['refresh_token'];
        }
        if ($refreshToken === '') {
            throw new TransportException('Google no entregó la credencial permanente (refresh_token). Vuelve a conectar y acepta los permisos.');
        }

        $expiresIn = max(60, (int) ($tokenResponse->json('expires_in') ?? 3600));
        $expiresAt = now()->addSeconds($expiresIn - 60)->toIso8601String();
        $connectedAt = now()->toIso8601String();

        DB::transaction(function () use ($email, $refreshToken, $accessToken, $expiresAt, $connectedAt, $idResponsable, $anterior): void {
            $setting = Configuracion::updateOrCreate(
                ['clave_configuracion' => self::SETTING_KEY],
                ['valor' => [
                    'email' => $email,
                    'refresh_token' => Crypt::encryptString($refreshToken),
                    'access_token' => Crypt::encryptString($accessToken),
                    'expires_at' => $expiresAt,
                    'connected_at' => $connectedAt,
                    'connected_by' => $idResponsable,
                ]],
            );
            RegistroAuditoria::record('gmail_connect', $setting, ['email' => $email]);

            $currentContact = trim((string) (Configuracion::values()['contact_email'] ?? ''));
            if ($currentContact === '' || ($anterior !== null && strtolower($currentContact) === strtolower($anterior['email']))) {
                $contactSetting = Configuracion::updateOrCreate(['clave_configuracion' => 'contact_email'], ['valor' => $email]);
                RegistroAuditoria::record('settings', $contactSetting, ['clave_configuracion' => 'contact_email']);
            }
        });

        return $email;
    }

    public function disconnect(): void
    {
        $anterior = $this->connection();
        DB::transaction(function () use ($anterior): void {
            $setting = Configuracion::where('clave_configuracion', self::SETTING_KEY)->first();
            if (! $setting) {
                return;
            }
            RegistroAuditoria::record('gmail_disconnect', $setting, ['email' => $anterior['email'] ?? null]);
            $setting->delete();
        });

        if ($anterior !== null && $anterior['refresh_token'] !== '') {
            try {
                $this->client()->timeout(3)->asForm()->post(self::REVOKE_URL, [
                    'token' => $anterior['refresh_token'],
                ]);
            } catch (\Throwable) {
                // La desconexión local se completa aunque Google no esté accesible.
            }
        }
    }

    public function enviarMensajeOriginal(string $rawMimeMessage): void
    {
        $accessToken = $this->tokenAccesoVigente(false);
        $payload = ['raw' => rtrim(strtr(base64_encode($rawMimeMessage), '+/', '-_'), '=')];

        try {
            $respuesta = $this->client()->withToken($accessToken)->acceptJson()->asJson()->post(self::SEND_URL, $payload);
            if ($respuesta->status() === 401) {
                $accessToken = $this->tokenAccesoVigente(true);
                $respuesta = $this->client()->withToken($accessToken)->acceptJson()->asJson()->post(self::SEND_URL, $payload);
            }
        } catch (ConnectionException $exception) {
            throw new TransportException('No se pudo conectar con gmail.googleapis.com.', 0, $exception);
        }

        if (! $respuesta->successful()) {
            throw new TransportException('Gmail API rechazó el envío del correo (HTTP '.$respuesta->status().'). Verifica la cuenta conectada.');
        }
    }

    private function tokenAccesoVigente(bool $forceRefresh): string
    {
        $credentials = $this->credentials();
        $connection = $this->connection();
        if ($credentials === null || $connection === null) {
            throw new TransportException('No hay una cuenta de Gmail conectada para enviar correos.');
        }

        if (! $forceRefresh && ! empty($connection['access_token']) && ! empty($connection['expires_at'])) {
            try {
                if (CarbonImmutable::parse($connection['expires_at'])->isFuture()) {
                    return $connection['access_token'];
                }
            } catch (\Throwable) {
                // Si la fecha almacenada no es válida se solicita un token nuevo.
            }
        }

        try {
            $respuesta = $this->client()->asForm()->acceptJson()->post(self::TOKEN_URL, [
                'client_id' => $credentials['client_id'],
                'client_secret' => $credentials['client_secret'],
                'refresh_token' => $connection['refresh_token'],
                'grant_type' => 'refresh_token',
            ]);
        } catch (ConnectionException $exception) {
            throw new TransportException('No fue posible renovar la sesión con Google.', 0, $exception);
        }

        $accessToken = (string) ($respuesta->json('access_token') ?? '');
        if (! $respuesta->successful() || $accessToken === '') {
            throw new TransportException('La autorización de Gmail caducó o fue revocada. Conecta nuevamente la cuenta desde Configuración del condominio.');
        }

        $expiresIn = max(60, (int) ($respuesta->json('expires_in') ?? 3600));
        $refreshToken = (string) ($respuesta->json('refresh_token') ?? $connection['refresh_token']);

        Configuracion::updateOrCreate(
            ['clave_configuracion' => self::SETTING_KEY],
            ['valor' => [
                'email' => $connection['email'],
                'refresh_token' => Crypt::encryptString($refreshToken),
                'access_token' => Crypt::encryptString($accessToken),
                'expires_at' => now()->addSeconds($expiresIn - 60)->toIso8601String(),
                'connected_at' => $connection['connected_at'],
                'connected_by' => $connection['connected_by'],
            ]],
        );

        return $accessToken;
    }

    private function client(): PendingRequest
    {
        $bundle = config('services.gmail.ca_bundle');

        return Http::withOptions(['verify' => is_string($bundle) && $bundle !== '' ? $bundle : true])
            ->connectTimeout(5)
            ->timeout(20);
    }
}
