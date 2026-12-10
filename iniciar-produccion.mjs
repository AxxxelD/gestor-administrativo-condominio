import { spawn, spawnSync } from 'node:child_process';
import {
    appendFileSync, closeSync, createReadStream, existsSync, mkdirSync,
    openSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync,
} from 'node:fs';
import { createServer, get, request as httpRequest } from 'node:http';
import { createConnection } from 'node:net';
import { dirname, extname, join, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const carpeta = dirname(fileURLToPath(import.meta.url));
process.chdir(carpeta);

const direccion = '127.0.0.1';
const puertoWeb = Number(process.env.PORT || 8000);
const puertoBaseTrabajadores = 8011;
const nombreTarea = 'GestorCondominioProduccion';
const carpetaPublica = resolve(carpeta, 'public');
const carpetaRegistros = join(carpeta, 'storage', 'logs');
const archivoRegistroProduccion = join(carpetaRegistros, 'produccion.log');
const usarArchivoRegistro = process.argv.includes('--archivo-registro');

mkdirSync(carpetaRegistros, { recursive: true });

const tiposMime = {
    '.css': 'text/css; charset=utf-8',
    '.ico': 'image/x-icon',
    '.jpeg': 'image/jpeg',
    '.jpg': 'image/jpeg',
    '.js': 'text/javascript; charset=utf-8',
    '.json': 'application/json; charset=utf-8',
    '.mjs': 'text/javascript; charset=utf-8',
    '.png': 'image/png',
    '.svg': 'image/svg+xml',
    '.txt': 'text/plain; charset=utf-8',
    '.webp': 'image/webp',
    '.woff2': 'font/woff2',
};

let cerrando = false;
let servidorHttp = null;
const procesosSupervisados = new Set();
const temporizadores = new Set();

function marcaTiempo() {
    return new Date().toISOString().replace('T', ' ').slice(0, 19);
}

function registrar(mensaje, esError = false) {
    const linea = `[${marcaTiempo()}] ${mensaje}`;
    if (usarArchivoRegistro) {
        try {
            appendFileSync(archivoRegistroProduccion, `${linea}\n`, 'utf8');
        } catch {
            // Si el archivo está bloqueado momentáneamente se continúa sin interrumpir el servicio.
        }
        return;
    }
    if (esError) console.error(linea);
    else console.log(linea);
}

function configuracion() {
    if (!existsSync('.env')) {
        throw new Error('Falta el archivo .env. Copia .env.example a .env y configura la base de datos.');
    }
    return Object.fromEntries(
        readFileSync('.env', 'utf8')
            .split(/\r?\n/)
            .filter((linea) => /^[A-Z_]+=/.test(linea))
            .map((linea) => {
                const corte = linea.indexOf('=');
                return [linea.slice(0, corte), linea.slice(corte + 1).trim().replace(/^(["'])(.*)\1$/, '$2')];
            }),
    );
}

function construirEntorno(datos) {
    const entorno = {
        ...process.env,
        APP_ENV: datos.APP_ENV === 'testing' ? 'production' : (datos.APP_ENV || 'production'),
        APP_DEBUG: 'false',
        NO_PROXY: [process.env.NO_PROXY, '127.0.0.1', 'localhost', '::1'].filter(Boolean).join(','),
    };
    entorno.no_proxy = entorno.NO_PROXY;
    return entorno;
}

function puertoAbierto(puerto, servidor = direccion) {
    return new Promise((resolver) => {
        const conexion = createConnection({ host: servidor, port: Number(puerto) });
        const terminar = (abierto) => {
            conexion.destroy();
            resolver(abierto);
        };
        conexion.setTimeout(1000);
        conexion.once('connect', () => terminar(true));
        conexion.once('error', () => terminar(false));
        conexion.once('timeout', () => terminar(false));
    });
}

function pagina(direccionPagina) {
    return new Promise((resolver) => {
        const solicitud = get(direccionPagina, { timeout: 3000 }, (respuesta) => {
            let texto = '';
            respuesta.setEncoding('utf8');
            respuesta.on('data', (fragmento) => { texto += fragmento; });
            respuesta.on('end', () => resolver({ estado: respuesta.statusCode, texto }));
            respuesta.on('error', () => resolver({ estado: 0, texto: '' }));
        });
        solicitud.on('error', () => resolver({ estado: 0, texto: '' }));
        solicitud.on('timeout', () => solicitud.destroy());
    });
}

async function esperar(comprobar, descripcion, intentos = 50) {
    for (let intento = 0; intento < intentos; intento++) {
        if (await comprobar()) return;
        await new Promise((resolver) => setTimeout(resolver, 250));
    }
    throw new Error(`No se pudo iniciar ${descripcion}. Revisa storage/logs/produccion.log.`);
}

function buscarPhp() {
    const candidatos = [process.env.PHP_BIN, 'php'].filter(Boolean);
    if (process.platform === 'win32' && process.env.LOCALAPPDATA) {
        const paquetes = join(process.env.LOCALAPPDATA, 'Microsoft', 'WinGet', 'Packages');
        if (existsSync(paquetes)) {
            for (const nombre of readdirSync(paquetes).filter((n) => n.startsWith('PHP.PHP.8.')).sort().reverse()) {
                candidatos.push(join(paquetes, nombre, 'php.exe'));
            }
        }
    }
    for (const candidato of candidatos) {
        if (spawnSync(candidato, ['-v'], { windowsHide: true, stdio: 'ignore', timeout: 5000 }).status === 0) {
            return candidato;
        }
    }
    throw new Error('No se encontró PHP 8. Indica su ruta en PHP_BIN o instálalo en el sistema.');
}

function buscarTailscale() {
    const candidatos = ['tailscale'];
    if (process.platform === 'win32') {
        candidatos.push(join(process.env.ProgramFiles || 'C:\\Program Files', 'Tailscale', 'tailscale.exe'));
    }
    for (const candidato of candidatos) {
        if (spawnSync(candidato, ['version'], { windowsHide: true, stdio: 'ignore', timeout: 3000 }).status === 0) {
            return candidato;
        }
    }
    return null;
}

function detectarUrlTailscale() {
    const tailscale = buscarTailscale();
    if (!tailscale) return null;
    const estado = spawnSync(tailscale, ['status', '--json'], { windowsHide: true, encoding: 'utf8', timeout: 4000 });
    if (estado.status !== 0 || !estado.stdout) return null;
    try {
        const json = JSON.parse(estado.stdout);
        const dns = String(json?.Self?.DNSName ?? '').replace(/\.$/, '');
        return dns ? `https://${dns}` : null;
    } catch {
        return null;
    }
}

async function iniciarBase(datos) {
    if (datos.DB_CONNECTION !== 'mysql') throw new Error('El proyecto requiere MySQL.');
    const servidor = datos.DB_HOST || direccion;
    const puerto = Number(datos.DB_PORT || 3307);
    if (await puertoAbierto(puerto, servidor)) {
        registrar('[Base de datos] MySQL disponible.');
        return;
    }
    const instalacion = join(process.env.ProgramFiles || 'C:/Program Files', 'MySQL', 'MySQL Server 8.4');
    const ejecutable = join(instalacion, 'bin', 'mysqld.exe');
    const ajustes = join(process.env.LOCALAPPDATA || '', 'CondominioMySQL', 'my.ini');
    if (process.platform !== 'win32' || !['127.0.0.1', 'localhost'].includes(servidor) || !existsSync(ejecutable) || !existsSync(ajustes)) {
        throw new Error('MySQL no está disponible. Inicia el servicio de MySQL y verifica DB_HOST y DB_PORT en .env.');
    }
    registrar('[Base de datos] Iniciando MySQL local…');
    const registroMysql = openSync(join(carpetaRegistros, 'mysql-local.log'), 'a');
    const base = spawn(ejecutable, [`--defaults-file=${ajustes}`, `--bind-address=${direccion}`, `--port=${puerto}`], {
        windowsHide: true,
        detached: true,
        stdio: ['ignore', registroMysql, registroMysql],
    });
    base.on('error', (error) => registrar(`[Base de datos] ${error.message}`, true));
    base.unref();
    closeSync(registroMysql);
    await esperar(() => puertoAbierto(puerto, servidor), 'MySQL');
}

function ejecutarComandoSincrono(comando, argumentos, entorno, descripcion) {
    const opciones = {
        cwd: carpeta,
        env: entorno,
        windowsHide: true,
        encoding: 'utf8',
        stdio: usarArchivoRegistro ? 'pipe' : 'inherit',
    };
    const resultado = spawnSync(comando, argumentos, opciones);
    if (usarArchivoRegistro) {
        if (resultado.stdout) registrar(resultado.stdout.trim());
        if (resultado.stderr) registrar(resultado.stderr.trim(), resultado.status !== 0);
    }
    if (resultado.status !== 0) {
        throw new Error(`Falló ${descripcion}.`);
    }
}

function supervisar(comando, argumentos, nombre, entorno, opcionesExtra = {}) {
    const iniciarProceso = () => {
        if (cerrando) return;
        let salida = 'inherit';
        let descriptor = null;
        if (usarArchivoRegistro) {
            descriptor = openSync(archivoRegistroProduccion, 'a');
            salida = ['ignore', descriptor, descriptor];
        }
        const hijo = spawn(comando, argumentos, {
            cwd: opcionesExtra.cwd || carpeta,
            env: entorno,
            windowsHide: true,
            stdio: salida,
        });
        if (descriptor !== null) closeSync(descriptor);
        procesosSupervisados.add(hijo);

        if (opcionesExtra.alIniciar) opcionesExtra.alIniciar(hijo);

        hijo.on('error', (error) => {
            registrar(`[${nombre}] Error: ${error.message}`, true);
        });

        hijo.on('exit', (codigo) => {
            procesosSupervisados.delete(hijo);
            if (opcionesExtra.alSalir) opcionesExtra.alSalir(codigo);
            if (cerrando) return;
            registrar(`[${nombre}] Finalizó (código ${codigo ?? 0}). Reiniciando en 2 segundos…`, codigo !== 0);
            const temporizador = setTimeout(() => {
                temporizadores.delete(temporizador);
                iniciarProceso();
            }, 2000);
            temporizadores.add(temporizador);
        });
    };

    iniciarProceso();
}

function servirArchivoEstatico(req, res) {
    if (!['GET', 'HEAD'].includes(req.method || '')) return false;
    let rutaUrl;
    try {
        rutaUrl = decodeURIComponent(new URL(req.url || '/', `http://${direccion}`).pathname);
    } catch {
        return false;
    }
    if (rutaUrl === '/' || rutaUrl.endsWith('.php') || rutaUrl.includes('/.')) return false;

    const rutaCompleta = resolve(carpetaPublica, `.${rutaUrl}`);
    if (!rutaCompleta.startsWith(`${carpetaPublica}${sep}`)) return false;
    if (!existsSync(rutaCompleta)) return false;

    let estadistica;
    try {
        estadistica = statSync(rutaCompleta);
    } catch {
        return false;
    }
    if (!estadistica.isFile()) return false;

    const extension = extname(rutaCompleta).toLowerCase();
    if (['.php', '.htaccess', '.config'].includes(extension)) return false;

    const inmutable = rutaUrl.startsWith('/build/assets/') || rutaUrl.startsWith('/fonts/');
    res.writeHead(200, {
        'Content-Type': tiposMime[extension] || 'application/octet-stream',
        'Content-Length': estadistica.size,
        'Cache-Control': inmutable ? 'public, max-age=31536000, immutable' : 'public, max-age=3600',
        'X-Content-Type-Options': 'nosniff',
    });

    if (req.method === 'HEAD') {
        res.end();
        return true;
    }

    const flujo = createReadStream(rutaCompleta);
    flujo.on('error', () => {
        if (!res.headersSent) res.writeHead(500);
        res.end();
    });
    flujo.pipe(res);
    return true;
}

function elegirTrabajador(trabajadores) {
    const disponibles = trabajadores.filter((t) => t.activo);
    const lista = disponibles.length ? disponibles : trabajadores;
    return lista.reduce((mejor, actual) => (actual.enCurso < mejor.enCurso ? actual : mejor), lista[0]);
}

function iniciarBalanceador(trabajadores) {
    return new Promise((resolver, rechazar) => {
        const servidor = createServer((req, res) => {
            if (servirArchivoEstatico(req, res)) return;

            const trabajador = elegirTrabajador(trabajadores);
            trabajador.enCurso++;
            let contabilizado = true;
            const liberar = () => {
                if (!contabilizado) return;
                contabilizado = false;
                trabajador.enCurso = Math.max(0, trabajador.enCurso - 1);
            };
            res.once('close', liberar);
            res.once('finish', liberar);

            const ipCliente = (req.socket.remoteAddress || direccion).replace(/^::ffff:/, '');
            const protocolo = req.headers['x-forwarded-proto'] || 'http';
            const anfitrion = req.headers['x-forwarded-host'] || req.headers.host || `${direccion}:${puertoWeb}`;
            const cabeceras = {
                ...req.headers,
                host: anfitrion,
                connection: 'close',
                'x-forwarded-for': req.headers['x-forwarded-for'] || ipCliente,
                'x-forwarded-proto': protocolo,
                'x-forwarded-host': anfitrion,
                'x-forwarded-port': req.headers['x-forwarded-port'] || (protocolo === 'https' ? '443' : String(puertoWeb)),
            };

            const proxy = httpRequest(
                {
                    host: direccion,
                    port: trabajador.puerto,
                    method: req.method,
                    path: req.url,
                    headers: cabeceras,
                    timeout: 120000,
                },
                (respuestaTrabajador) => {
                    res.writeHead(respuestaTrabajador.statusCode || 502, respuestaTrabajador.headers);
                    respuestaTrabajador.pipe(res);
                },
            );

            proxy.on('timeout', () => {
                proxy.destroy(new Error('Tiempo de espera agotado en trabajador PHP'));
            });

            proxy.on('error', (error) => {
                liberar();
                registrar(`[Balanceador] Error en trabajador puerto ${trabajador.puerto}: ${error.message}`, true);
                if (!res.headersSent) {
                    const aceptaJson = String(req.headers.accept || '').includes('application/json') || String(req.url || '').startsWith('/api/');
                    res.writeHead(502, {
                        'Content-Type': aceptaJson ? 'application/json; charset=utf-8' : 'text/plain; charset=utf-8',
                    });
                    res.end(
                        aceptaJson
                            ? JSON.stringify({ message: 'El servidor está procesando o reiniciando un trabajador. Intenta de nuevo en unos segundos.' })
                            : 'El servidor está reiniciando un trabajador. Intenta nuevamente en unos segundos.',
                    );
                } else {
                    res.end();
                }
            });

            req.pipe(proxy);
        });

        servidor.once('error', rechazar);
        servidor.listen(puertoWeb, direccion, () => {
            servidor.removeListener('error', rechazar);
            resolver(servidor);
        });
    });
}

function apagar(codigo = 0) {
    if (cerrando) return;
    cerrando = true;
    for (const temporizador of temporizadores) clearTimeout(temporizador);
    temporizadores.clear();
    if (servidorHttp) {
        try { servidorHttp.close(); } catch {}
    }
    for (const proceso of procesosSupervisados) {
        if (!proceso.pid || proceso.exitCode !== null) continue;
        if (process.platform === 'win32') {
            spawnSync('taskkill', ['/PID', String(proceso.pid), '/T', '/F'], { windowsHide: true, stdio: 'ignore' });
        } else {
            proceso.kill('SIGTERM');
        }
    }
    registrar('Servidor de producción detenido. La base de datos conserva todos los registros.');
    process.exit(codigo);
}

function instalarInicioAutomatico() {
    if (process.platform !== 'win32') {
        throw new Error('El registro en el Programador de tareas es exclusivo de Windows.');
    }
    const carpetaFramework = join(carpeta, 'storage', 'framework');
    mkdirSync(carpetaFramework, { recursive: true });
    const rutaVbs = join(carpetaFramework, 'iniciar-produccion-oculto.vbs');
    const rutaNode = process.execPath.replace(/"/g, '""');
    const rutaScript = join(carpeta, 'iniciar-produccion.mjs').replace(/"/g, '""');
    const contenidoVbs = [
        'Set shell = CreateObject("WScript.Shell")',
        `shell.CurrentDirectory = "${carpeta.replace(/"/g, '""')}"`,
        `codigo = shell.Run("""${rutaNode}"" ""${rutaScript}"" --archivo-registro", 0, True)`,
        'WScript.Quit codigo',
        '',
    ].join('\r\n');
    writeFileSync(rutaVbs, contenidoVbs, 'utf8');

    const comandoPs = `
$ErrorActionPreference = 'Stop'
$vbs = '${rutaVbs.replace(/'/g, "''")}'
$dir = '${carpeta.replace(/'/g, "''")}'
$action = New-ScheduledTaskAction -Execute 'wscript.exe' -Argument "//B //Nologo \`"$vbs\`"" -WorkingDirectory $dir
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) -MultipleInstances IgnoreNew
$esAdmin = ([Security.Principal.WindowsPrincipal] [Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if ($esAdmin) {
    $trigger = New-ScheduledTaskTrigger -AtStartup
    Register-ScheduledTask -TaskName '${nombreTarea}' -Action $action -Trigger $trigger -Settings $settings -Description 'Servidor web concurrente, cola de correos y respaldos del Gestor de Condominio' -Force | Out-Null
    Write-Output 'MODO:Al encender la PC (AtStartup)'
} else {
    $trigger = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
    Register-ScheduledTask -TaskName '${nombreTarea}' -Action $action -Trigger $trigger -Settings $settings -Description 'Servidor web concurrente, cola de correos y respaldos del Gestor de Condominio' -Force | Out-Null
    Write-Output 'MODO:Al iniciar sesión en Windows (AtLogOn)'
}
`;
    const resultado = spawnSync('powershell.exe', ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', comandoPs], {
        windowsHide: true,
        encoding: 'utf8',
    });
    if (resultado.status !== 0) {
        throw new Error(`No se pudo registrar la tarea programada: ${(resultado.stderr || resultado.stdout || '').trim()}`);
    }
    const modo = (resultado.stdout || '').trim().replace('MODO:', '') || 'Automático';
    console.log(`Tarea programada «${nombreTarea}» instalada correctamente (${modo}).`);
    console.log(`Registros en segundo plano: ${archivoRegistroProduccion}`);
    if (modo.includes('AtLogOn')) {
        console.log('Consejo: Si ejecutas «npm run produccion:instalar-inicio» en una terminal como Administrador, quedará configurada para arrancar apenas encienda la PC incluso antes de iniciar sesión.');
    }
}

function desinstalarInicioAutomatico() {
    if (process.platform !== 'win32') {
        throw new Error('El Programador de tareas es exclusivo de Windows.');
    }
    const resultado = spawnSync('schtasks', ['/Delete', '/TN', nombreTarea, '/F'], {
        windowsHide: true,
        encoding: 'utf8',
    });
    if (resultado.status !== 0) {
        console.log(`La tarea «${nombreTarea}» no estaba registrada o ya fue eliminada.`);
        return;
    }
    console.log(`Tarea programada «${nombreTarea}» eliminada del inicio automático.`);
}

async function comprobarEstado(datos) {
    const base = datos.DB_CONNECTION === 'mysql' && await puertoAbierto(datos.DB_PORT || 3307, datos.DB_HOST || direccion);
    const salud = await pagina(`http://${direccion}:${puertoWeb}/up`);
    const compilado = existsSync(join(carpetaPublica, 'build', 'manifest.json')) && !existsSync(join(carpetaPublica, 'hot'));
    const tarea = process.platform === 'win32'
        && spawnSync('schtasks', ['/Query', '/TN', nombreTarea], { windowsHide: true, stdio: 'ignore' }).status === 0;
    const urlTailscale = detectarUrlTailscale();

    console.log(`Base de datos MySQL: ${base ? 'disponible' : 'apagada'}`);
    console.log(`Servidor de producción (http://${direccion}:${puertoWeb}): ${salud.estado === 200 ? 'activo' : 'apagado'}`);
    console.log(`Archivos compilados (sin Vite): ${compilado ? 'listos' : 'pendientes (se compilan al iniciar)'}`);
    console.log(`Inicio automático en Windows (${nombreTarea}): ${tarea ? 'instalado' : 'no instalado (usa npm run produccion:instalar-inicio)'}`);
    console.log(`Dirección Tailscale detectada: ${urlTailscale ?? 'Tailscale no conectado o sin sesión activa'}`);
    process.exitCode = base && salud.estado === 200 ? 0 : 1;
}

async function iniciar() {
    const datos = configuracion();
    if (process.argv.includes('--instalar-inicio')) return instalarInicioAutomatico();
    if (process.argv.includes('--desinstalar-inicio')) return desinstalarInicioAutomatico();
    if (process.argv.includes('--estado')) return comprobarEstado(datos);

    if (!existsSync('vendor/autoload.php')) throw new Error('Ejecuta composer install antes de iniciar.');

    if (await puertoAbierto(puertoWeb)) {
        const salud = await pagina(`http://${direccion}:${puertoWeb}/up`);
        if (salud.estado === 200) {
            registrar(`[Producción] El servidor ya está activo en http://${direccion}:${puertoWeb}.`);
            return;
        }
        throw new Error(`El puerto ${puertoWeb} está ocupado por otro programa. Ciérralo antes de iniciar producción.`);
    }

    if (datos.APP_DEBUG === 'true') {
        registrar('[Aviso de seguridad] .env tiene APP_DEBUG=true. Este iniciador fuerza APP_DEBUG=false en memoria; cámbialo también en .env.');
    }

    const entorno = construirEntorno(datos);
    const php = buscarPhp();

    rmSync(join(carpetaPublica, 'hot'), { force: true });

    if (!existsSync(join(carpetaPublica, 'build', 'manifest.json'))) {
        const viteCli = join(carpeta, 'node_modules', 'vite', 'bin', 'vite.js');
        if (!existsSync(viteCli)) {
            throw new Error('Faltan los recursos compilados (public/build) y node_modules. Ejecuta npm install && npm run build.');
        }
        registrar('[Compilación] Compilando interfaz con Vite para producción…');
        ejecutarComandoSincrono(process.execPath, [viteCli, 'build'], entorno, 'npm run build');
    }

    await iniciarBase(datos);

    registrar('[Laravel] Aplicando migraciones pendientes y optimizando cachés de producción…');
    ejecutarComandoSincrono(php, ['artisan', 'migrate', '--force', '--no-interaction'], entorno, 'migraciones');
    ejecutarComandoSincrono(php, ['artisan', 'config:cache', '--no-interaction'], entorno, 'config:cache');
    ejecutarComandoSincrono(php, ['artisan', 'route:cache', '--no-interaction'], entorno, 'route:cache');
    ejecutarComandoSincrono(php, ['artisan', 'view:cache', '--no-interaction'], entorno, 'view:cache');

    const cantidadTrabajadores = Math.min(16, Math.max(2, Number(datos.WEB_WORKERS || 4)));
    const enrutadorLaravel = existsSync(join(carpeta, 'server.php'))
        ? join(carpeta, 'server.php')
        : join(carpeta, 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php');

    const trabajadores = [];
    for (let indice = 0; indice < cantidadTrabajadores; indice++) {
        const puerto = puertoBaseTrabajadores + indice;
        const estadoTrabajador = { puerto, activo: false, enCurso: 0 };
        trabajadores.push(estadoTrabajador);
        supervisar(
            php,
            ['-d', 'variables_order=EGPCS', '-S', `${direccion}:${puerto}`, enrutadorLaravel],
            `Web #${indice + 1}`,
            entorno,
            {
                cwd: carpetaPublica,
                alIniciar: () => { estadoTrabajador.activo = true; },
                alSalir: () => {
                    estadoTrabajador.activo = false;
                    estadoTrabajador.enCurso = 0;
                },
            },
        );
    }

    await esperar(
        async () => (await Promise.all(trabajadores.map((t) => puertoAbierto(t.puerto)))).every(Boolean),
        'trabajadores PHP',
    );

    servidorHttp = await iniciarBalanceador(trabajadores);
    await esperar(async () => (await pagina(`http://${direccion}:${puertoWeb}/up`)).estado === 200, 'balanceador HTTP');

    supervisar(php, ['artisan', 'schedule:work', '--no-interaction'], 'Tareas programadas y respaldos', entorno);
    supervisar(
        php,
        ['artisan', 'queue:work', '--sleep=1', '--tries=3', '--timeout=60', '--max-time=3600', '--no-interaction'],
        'Cola de correos',
        entorno,
    );

    const urlTailscale = detectarUrlTailscale();
    registrar(`LISTO EN PRODUCCIÓN (${cantidadTrabajadores} trabajadores simultáneos, sin Vite).`);
    registrar(`Acceso local: http://${direccion}:${puertoWeb}`);
    if (urlTailscale) {
        registrar(`Dominio Tailscale detectado: ${urlTailscale} (actívalo con: tailscale funnel --bg ${puertoWeb})`);
    } else {
        registrar(`Para publicar en Internet gratis con Tailscale: tailscale funnel --bg ${puertoWeb}`);
    }
    registrar('Respaldo automático diario de MySQL y comprobantes activo (02:30 a. m.).');
}

process.on('SIGINT', () => apagar(0));
process.on('SIGTERM', () => apagar(0));
iniciar().catch((error) => {
    registrar(`No se pudo iniciar producción: ${error.message}`, true);
    apagar(1);
});
