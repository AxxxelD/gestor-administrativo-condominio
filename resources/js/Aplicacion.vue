<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import {
    AlertCircle, ArrowDownLeft, ArrowRight, ArrowUpRight, Banknote, Building2, CalendarDays,
    BookOpen, Check, Clock, Copy, Download, ExternalLink, Eye, EyeOff, FileText, Home, Leaf, LoaderCircle,
    LogOut, Mail, Menu, Paperclip, Pencil, Plus, RefreshCw, Search, Send, Settings, ShieldCheck,
    Trash2, Users, Wallet, X,
} from '@lucide/vue';
import DialogoFormulario from './components/DialogoFormulario.vue';
import PortalResidente from './components/PortalResidente.vue';
import AccesoCuenta from './components/AccesoCuenta.vue';
import ReportesDePago from './components/ReportesDePago.vue';
import MarcaCondominio from './components/MarcaCondominio.vue';
import IlustracionTerrazas from './components/IlustracionTerrazas.vue';
import SelectorInmueble from './components/SelectorInmueble.vue';
import { api, importeDecimal, mostrarFecha, mostrarMes, formatearImporte, fechaLocal } from './api';

const props = defineProps({ initialName: { type: String, required: true } });

const navigation = [
    { id: 'home', label: 'Inicio', icon: Home },
    { id: 'community', label: 'Comunidad', icon: Building2, permission: 'community.view' },
    { id: 'periods', label: 'Anticipos', icon: CalendarDays, permission: 'finance.view' },
    { id: 'payments', label: 'Pagos', icon: ArrowDownLeft, permission: 'payments.view' },
    { id: 'treasury', label: 'Gastos y bancos', icon: Wallet, permission: 'treasury.view' },
    { id: 'documents', label: 'Documentos', icon: FileText, permission: 'reports.view' },
    { id: 'users', label: 'Usuarios', icon: Users, permission: 'users.manage' },
];
const categories = {
    sector_fixed: 'Gastos fijos del sector',
    sector_variable: 'Gastos variables del sector',
    common_fixed: 'Gastos comunes fijos',
    common_variable: 'Gastos comunes variables',
};
const occupancyLabels = { occupied: 'Ocupado', rented: 'Alquilado', vacant: 'Desocupado' };
const relationshipLabels = { owner: 'Propietario', tenant: 'Inquilino', resident: 'Residente' };
const roleLabels = { superuser: 'Superusuario', admin: 'Administrador', assistant: 'Asistente', resident: 'Residente' };
const accessPage = ['/acceso', '/acceso/clave'].includes(window.location.pathname);
const fundLabels = { operating: 'Operativo', reserve: 'Reserva', provision: 'Provisión' };
const activityLabels = {
    create: 'Creación', update: 'Actualización', save: 'Registro guardado', delete: 'Retiro de borrador',
    issue: 'Emisión de cuotas', payment: 'Pago recibido', expense: 'Gasto pagado', void: 'Anulación',
    opening: 'Apertura de saldo', attach: 'Comprobante adjunto', load_recurring: 'Carga de gastos habituales',
    rate: 'Registro de tasa', settings: 'Configuración', email_prepare: 'Preparación de correo',
    invite: 'Envío de invitación', submit_payment: 'Reporte de transferencia', review_payment: 'Revisión de transferencia',
    gmail_connect: 'Conexión de Gmail', gmail_disconnect: 'Desconexión de Gmail', gmail_test: 'Correo de prueba',
    gmail_credentials: 'Credenciales de Google Cloud',
};
const entityLabels = {
    properties: 'Inmueble', people: 'Persona', occupancies: 'Relación con inmueble', financial_periods: 'Período',
    period_items: 'Concepto', expense_templates: 'Gasto habitual', bank_accounts: 'Cuenta bancaria',
    payments: 'Pago', expenses: 'Gasto', users: 'Usuario', exchange_rates: 'Tasa', deliveries: 'Correo',
    settings: 'Configuración', fund_openings: 'Fondo',
    inmuebles: 'Inmueble', personas: 'Persona', ocupaciones: 'Relación con inmueble', periodos_financieros: 'Período',
    partidas_periodo: 'Concepto', plantillas_gasto: 'Gasto habitual', cuentas_bancarias: 'Cuenta bancaria',
    pagos: 'Pago', gastos: 'Gasto', usuarios: 'Usuario', tasas_cambio: 'Tasa', envios: 'Correo',
    configuraciones: 'Configuración', aperturas_fondo: 'Fondo', reportes_pago: 'Reporte de pago',
};
const permissionLabels = {
    'community.view': 'Consultar comunidad', 'community.manage': 'Gestionar comunidad',
    'finance.view': 'Consultar períodos', 'finance.manage': 'Gestionar períodos y cuotas',
    'payments.view': 'Consultar pagos', 'payments.manage': 'Registrar y verificar pagos',
    'treasury.view': 'Consultar gastos y bancos', 'treasury.manage': 'Gestionar gastos y fondos',
    'reports.view': 'Consultar documentos', 'communications.manage': 'Enviar correos',
    'users.manage': 'Administrar usuarios',
};

const user = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const loadingUsers = ref(false);
const loadingRate = ref(false);
const busy = ref(false);
const mobileMenu = ref(false);
const mobileMenuButtonRef = ref(null);
const page = ref('home');
const pestanaComunidad = ref('properties');
const pestanaTesoreria = ref('expenses');
const pestanaDocumentos = ref('charges');
const search = ref('');
const idPeriodoSeleccionado = ref(null);
const error = ref('');
const notice = ref('');
const dialog = ref(null);
const dialogError = ref('');
const fieldErrors = ref({});
const confirmAction = ref(null);
const confirming = ref(false);
const filtroInmueble = ref('all');
const ordenInmuebles = ref('code');
const filtrosPagos = reactive({ search: '', bank: '', month: '', status: 'all' });
const paginaPagos = ref(1);
const filtrosGastos = reactive({ search: '', bank: '', fund: 'all', month: '' });
const paginaGastos = ref(1);
const filtrosCargos = reactive({ search: '', periodId: '' });
const paginaCargos = ref(1);
const filtrosEnvios = reactive({ search: '', status: 'all' });
const paginaEnvios = ref(1);
const PAGE_SIZE = 25;
const CHARGES_PAGE_SIZE = 30;
const form = reactive({});
const login = reactive({ email: '', password: '', remember: false });
const mostrarClaveAcceso = ref(false);
const copiedInvitation = ref(false);
const invitationInputRef = ref(null);
const copiedRedirectUri = ref(false);
const redirectUriInputRef = ref(null);
const gmailBusy = ref(false);
const gmailMessage = ref('');
const gmailError = ref('');
const testEmailRecipient = ref('');
const showGmailGuide = ref(false);
const gmailCredentials = reactive({ client_id: '', client_secret: '' });
const gmailCredentialErrors = ref({});
const gmailRedirectNeedsHttps = computed(() => {
    const uri = workspace.gmail?.redirect_uri ?? '';
    return uri.startsWith('http://') && !/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?\//.test(uri);
});
const gmailGuideSteps = computed(() => {
    const status = workspace.gmail ?? {};
    return [
        {
            title: 'Crea un proyecto en Google Cloud',
            text: 'Entra con la cuenta de Google del condominio y crea un proyecto con un nombre como «Condominio».',
            link: 'https://console.cloud.google.com/projectcreate', linkLabel: 'Crear proyecto',
            done: Boolean(status.configured),
        },
        {
            title: 'Habilita la API de Gmail',
            text: 'Con el proyecto seleccionado, abre la API de Gmail (gmail.googleapis.com) y pulsa «Habilitar».',
            link: 'https://console.cloud.google.com/apis/library/gmail.googleapis.com', linkLabel: 'Abrir API de Gmail',
            done: Boolean(status.configured),
        },
        {
            title: 'Configura la pantalla de consentimiento',
            text: 'Elige el tipo «Externo», escribe el nombre del condominio y tu correo de soporte. Al terminar, pulsa «Publicar aplicación» para dejarla «En producción»; si queda en modo de prueba, la conexión caduca cada 7 días.',
            link: 'https://console.cloud.google.com/auth/branding', linkLabel: 'Abrir pantalla de consentimiento',
            done: Boolean(status.configured),
        },
        {
            title: 'Crea el ID de cliente OAuth',
            text: 'En «Clientes», crea un cliente de tipo «Aplicación web» y pega en «URI de redireccionamiento autorizados» la dirección que aparece abajo.',
            link: 'https://console.cloud.google.com/auth/clients', linkLabel: 'Abrir clientes OAuth',
            redirect: true,
            done: Boolean(status.configured),
        },
        {
            title: 'Pega aquí el ID y el secreto del cliente',
            text: 'Google los muestra al crear el cliente. Se guardan cifrados en la base de datos; nadie más los verá en la aplicación.',
            credentials: true,
            done: Boolean(status.configured),
        },
        {
            title: 'Conecta la cuenta y envía una prueba',
            text: 'Pulsa «Conectar cuenta de Gmail», elige la cuenta del condominio, acepta el permiso para enviar correos y luego usa «Enviar correo de prueba».',
            done: Boolean(status.connected),
        },
    ];
});
const accounts = ref([]);
const availablePermissions = ref(Object.keys(permissionLabels));
const statement = ref(null);
const attachmentFile = ref(null);
const workspace = reactive({
    dashboard: {}, properties: [], people: [], occupancies: [], periods: [], items: [],
    banks: [], payments: [], submissions: [], expenses: [], templates: [], rates: [], settings: {},
    charges: [], deliveries: [], fund_openings: [], audit: [], mail_mode: 'log', gmail: null,
});

const can = (permission) => !permission || user.value?.capabilities?.includes(permission);
const condominiumName = computed(() => workspace.settings.condominium_name ?? props.initialName);
let settingsRequest = 0;
let settingsChannel;

function aplicarConfiguracion(settings) {
    settingsRequest++;
    workspace.settings = settings;
}

async function actualizarConfiguracion() {
    if (document.hidden) return;
    const request = ++settingsRequest;
    try {
        const settings = await api('/api/condominium');
        if (request === settingsRequest) aplicarConfiguracion(settings);
    } catch {
        // Una pestaña sin conexión conserva la última configuración recibida.
    }
}

watch(condominiumName, (name) => { document.title = `${name} · Gestión del condominio`; });
const visibleNavigation = computed(() => navigation.filter((item) => can(item.permission)));
const currentNavigation = computed(() => navigation.find((item) => item.id === page.value) ?? navigation[0]);
const periodoSeleccionado = computed(() => workspace.periods.find((period) => period.id === Number(idPeriodoSeleccionado.value)));
const partidasPeriodo = computed(() => workspace.items.filter((item) => item.financial_period_id === periodoSeleccionado.value?.id));
const ocupacionesVigentes = computed(() => workspace.occupancies.filter((occupancy) => {
    const today = fechaLocal();
    return String(occupancy.starts_on).slice(0, 10) <= today && (!occupancy.ends_on || String(occupancy.ends_on).slice(0, 10) >= today);
}));
const resumenPeriodo = computed(() => {
    if (!periodoSeleccionado.value) return {};
    if (periodoSeleccionado.value.status === 'issued') return periodoSeleccionado.value;

    const net = partidasPeriodo.value.reduce((sum, item) => sum + Number(item.amount_usd_cents), 0);
    const reserve = Math.round(net * periodoSeleccionado.value.reserve_basis_points / 10000);
    const total = net + reserve;
    const units = workspace.settings.units_count;
    const unit = Math.round(total / units);

    return {
        net_usd_cents: net,
        reserve_usd_cents: reserve,
        total_usd_cents: total,
        unit_charge_usd_cents: unit,
        units_count: units,
        rounding_adjustment_usd_cents: unit * units - total,
    };
});
const rateEquivalentCents = computed(() => {
    if (!(Number(form.rate) > 0)) return 0;
    return Math.round(Number(form.amount_bs || 0) / Number(form.rate) * 100);
});
const splitCents = computed(() => (form.splits ?? []).reduce((total, split) => total + Math.round(Number(split.amount_usd || 0) * 100), 0));
const inmueblesEncontrados = computed(() => workspace.properties.filter((property) => {
    const related = ocupacionesVigentes.value.filter((occupancy) => occupancy.property_id === property.id);
    const names = related.map((occupancy) => nombrePersona(occupancy.person_id)).join(' ');
    return `${property.code} ${names}`.toLowerCase().includes(search.value.toLowerCase());
}));
const conteosPorFiltroInmueble = computed(() => {
    const all = inmueblesEncontrados.value;
    return {
        all: all.length,
        debt: all.filter((p) => p.active && saldoDe(p) > 0).length,
        solvent: all.filter((p) => p.active && saldoDe(p) <= 0).length,
        rented: all.filter((p) => p.occupancy_status === 'rented').length,
        inactive: all.filter((p) => !p.active).length,
    };
});
const inmueblesFiltrados = computed(() => {
    const list = inmueblesEncontrados.value.filter((property) => {
        if (filtroInmueble.value === 'debt') return property.active && saldoDe(property) > 0;
        if (filtroInmueble.value === 'solvent') return property.active && saldoDe(property) <= 0;
        if (filtroInmueble.value === 'rented') return property.occupancy_status === 'rented';
        if (filtroInmueble.value === 'inactive') return !property.active;
        return true;
    });
    if (ordenInmuebles.value === 'debt_desc') {
        return [...list].sort((a, b) => saldoDe(b) - saldoDe(a) || a.code.localeCompare(b.code));
    }
    if (ordenInmuebles.value === 'credit_desc') {
        return [...list].sort((a, b) => saldoDe(a) - saldoDe(b) || a.code.localeCompare(b.code));
    }
    return list;
});
const personasFiltradas = computed(() => workspace.people.filter((person) => `${person.name} ${person.identity_number} ${person.email}`.toLowerCase().includes(search.value.toLowerCase())));
const cantidadReportesPendientes = computed(() => workspace.submissions.filter((item) => item.status === 'pending').length);
const estadisticasSolvencia = computed(() => {
    const active = workspace.properties.filter((property) => property.active);
    const solvent = active.filter((property) => saldoDe(property) <= 0).length;
    const withDebt = active.length - solvent;
    return {
        active: active.length,
        solvent,
        withDebt,
        rate: active.length ? Math.round((solvent / active.length) * 100) : 100,
    };
});
function monthList(records, field) {
    return [...new Set(records.map((item) => String(item[field] ?? '').slice(0, 7)).filter(Boolean))].sort().reverse();
}
const mesesPagos = computed(() => monthList(workspace.payments, 'paid_on'));
const pagosFiltrados = computed(() => workspace.payments.filter((payment) => {
    const query = filtrosPagos.search.trim().toLowerCase();
    if (query && !String(payment.reference ?? '').toLowerCase().includes(query)) return false;
    if (filtrosPagos.bank && String(payment.bank_account_id) !== String(filtrosPagos.bank)) return false;
    if (filtrosPagos.month && !String(payment.paid_on ?? '').startsWith(filtrosPagos.month)) return false;
    const isVoid = ['void', 'voided'].includes(payment.status);
    if (filtrosPagos.status === 'posted' && isVoid) return false;
    if (filtrosPagos.status === 'voided' && !isVoid) return false;
    return true;
}));
const paymentsTotalPages = computed(() => Math.max(1, Math.ceil(pagosFiltrados.value.length / PAGE_SIZE)));
const pagosPaginados = computed(() => pagosFiltrados.value.slice((paginaPagos.value - 1) * PAGE_SIZE, paginaPagos.value * PAGE_SIZE));

const mesesGastos = computed(() => monthList(workspace.expenses, 'paid_on'));
const gastosFiltrados = computed(() => workspace.expenses.filter((expense) => {
    const query = filtrosGastos.search.trim().toLowerCase();
    if (query && !`${expense.description} ${expense.reference ?? ''}`.toLowerCase().includes(query)) return false;
    if (filtrosGastos.bank && String(expense.bank_account_id) !== String(filtrosGastos.bank)) return false;
    if (filtrosGastos.fund !== 'all' && expense.fund !== filtrosGastos.fund) return false;
    if (filtrosGastos.month && !String(expense.paid_on ?? '').startsWith(filtrosGastos.month)) return false;
    return true;
}));
const expensesTotalPages = computed(() => Math.max(1, Math.ceil(gastosFiltrados.value.length / PAGE_SIZE)));
const gastosPaginados = computed(() => gastosFiltrados.value.slice((paginaGastos.value - 1) * PAGE_SIZE, paginaGastos.value * PAGE_SIZE));

const cargosFiltrados = computed(() => workspace.charges.filter((charge) => {
    const query = filtrosCargos.search.trim().toLowerCase();
    const code = codigoInmueble(charge.property_id).toLowerCase();
    const desc = String(charge.description ?? 'Cuota del condominio').toLowerCase();
    if (query && !`${code} ${desc}`.includes(query)) return false;
    if (filtrosCargos.periodId && String(charge.financial_period_id) !== String(filtrosCargos.periodId)) return false;
    return true;
}));
const chargesTotalPages = computed(() => Math.max(1, Math.ceil(cargosFiltrados.value.length / CHARGES_PAGE_SIZE)));
const cargosPaginados = computed(() => cargosFiltrados.value.slice((paginaCargos.value - 1) * CHARGES_PAGE_SIZE, paginaCargos.value * CHARGES_PAGE_SIZE));

const enviosFiltrados = computed(() => workspace.deliveries.filter((delivery) => {
    const query = filtrosEnvios.search.trim().toLowerCase();
    const recipient = String(delivery.recipient ?? delivery.email ?? delivery.to_email ?? '').toLowerCase();
    if (query && !`${delivery.subject ?? ''} ${recipient}`.toLowerCase().includes(query)) return false;
    if (filtrosEnvios.status !== 'all' && delivery.status !== filtrosEnvios.status) return false;
    return true;
}));
const deliveriesTotalPages = computed(() => Math.max(1, Math.ceil(enviosFiltrados.value.length / PAGE_SIZE)));
const enviosPaginados = computed(() => enviosFiltrados.value.slice((paginaEnvios.value - 1) * PAGE_SIZE, paginaEnvios.value * PAGE_SIZE));

watch(filtrosPagos, () => { paginaPagos.value = 1; });
watch(filtrosGastos, () => { paginaGastos.value = 1; });
watch(filtrosCargos, () => { paginaCargos.value = 1; });
watch(filtrosEnvios, () => { paginaEnvios.value = 1; });
const movimientosRecientes = computed(() => [
    ...workspace.payments.map((payment) => ({ ...payment, type: 'payment', label: `Transferencia ${payment.reference}`, direction: 'in' })),
    ...workspace.expenses.map((expense) => ({ ...expense, type: 'expense', label: expense.description, direction: 'out' })),
].sort((a, b) => String(b.paid_on).localeCompare(String(a.paid_on)) || b.id - a.id).slice(0, 6));
const maximumCashFlow = computed(() => Math.max(Number(workspace.dashboard.collected_month_bs_cents || 0), Number(workspace.dashboard.spent_month_bs_cents || 0), 1));
const currentDateLabel = new Intl.DateTimeFormat('es-VE', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'America/Caracas' }).format(new Date());

function nombrePersona(id) {
    return workspace.people.find((person) => person.id === Number(id))?.name ?? 'Sin asignar';
}

function codigoInmueble(id) {
    return workspace.properties.find((property) => property.id === Number(id))?.code ?? '—';
}

function nombreBanco(id) {
    return workspace.banks.find((bank) => bank.id === Number(id))?.name ?? '—';
}

function ocupantesDe(propertyId, relationship) {
    return ocupacionesVigentes.value
        .filter((occupancy) => occupancy.property_id === propertyId && (!relationship || occupancy.relationship === relationship))
        .map((occupancy) => nombrePersona(occupancy.person_id)).join(', ') || 'Sin asignar';
}

function saldoDe(property) {
    return Number(property.balance_usd_cents ?? property.debt_usd_cents ?? 0);
}

function totalCargo(charge) {
    return Number(charge.principal_usd_cents ?? 0) + Number(charge.reserve_usd_cents ?? 0);
}

function setForm(values) {
    Object.keys(form).forEach((key) => delete form[key]);
    Object.assign(form, values);
}

function abrirDialogo(kind, title, path, values, options = {}) {
    dialogError.value = '';
    fieldErrors.value = {};
    copiedInvitation.value = false;
    setForm(values);
    dialog.value = { kind, title, path, method: 'POST', ...options };
}

async function copiarEnlaceInvitacion() {
    if (!form.url) return;
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(form.url);
        } else if (invitationInputRef.value instanceof HTMLInputElement) {
            invitationInputRef.value.select();
            document.execCommand('copy');
        }
        copiedInvitation.value = true;
        setTimeout(() => { copiedInvitation.value = false; }, 2500);
    } catch {
        invitationInputRef.value?.select();
    }
}

function abrirInmueble(property = null) {
    abrirDialogo('property', property ? 'Editar inmueble' : 'Agregar inmueble', `/api/properties${property ? `/${property.id}` : ''}`, {
        code: property?.code ?? '', occupancy_status: property?.occupancy_status ?? 'occupied', active: property?.active ?? true,
    }, { method: property ? 'PUT' : 'POST' });
}

function abrirPersona(person = null) {
    abrirDialogo('person', person ? 'Editar persona' : 'Agregar persona', `/api/people${person ? `/${person.id}` : ''}`, {
        name: person?.name ?? '', identity_number: person?.identity_number ?? '', email: person?.email ?? '', phone: person?.phone ?? '',
    }, { method: person ? 'PUT' : 'POST' });
}

function abrirOcupacion(occupancy = null) {
    abrirDialogo('occupancy', occupancy ? 'Editar relación con inmueble' : 'Vincular persona e inmueble', `/api/occupancies${occupancy ? `/${occupancy.id}` : ''}`, {
        property_id: occupancy?.property_id ?? '', person_id: occupancy?.person_id ?? '', relationship: occupancy?.relationship ?? 'owner', payment_responsible: occupancy?.payment_responsible ?? false,
        starts_on: occupancy?.starts_on?.slice(0, 10) ?? fechaLocal(), ends_on: occupancy?.ends_on?.slice(0, 10) ?? '',
    }, { method: occupancy ? 'PUT' : 'POST' });
}

function abrirSaldoInicial(property) {
    abrirDialogo('opening', `Saldo inicial · ${property.code}`, `/api/properties/${property.id}/opening`, { amount_usd: '', date: fechaLocal() });
}

function abrirPeriodo() {
    abrirDialogo('period', 'Preparar un nuevo período', '/api/periods', { month: fechaLocal().slice(0, 7), reserve_percentage: 10 });
}

function abrirPartida(item = null) {
    abrirDialogo('item', item ? 'Editar concepto del período' : 'Agregar concepto al período', item ? `/api/items/${item.id}` : `/api/periods/${periodoSeleccionado.value.id}/items`, {
        description: item?.description ?? '', category: item?.category ?? 'sector_fixed', amount_usd: item ? importeDecimal(item.amount_usd_cents) : '', is_provision: item?.is_provision ?? false,
        service_date: item?.service_date?.slice(0, 10) ?? '',
    }, { method: item ? 'PUT' : 'POST' });
}

function abrirPlantilla(template = null) {
    abrirDialogo('template', template ? 'Editar gasto habitual' : 'Agregar gasto habitual', `/api/templates${template ? `/${template.id}` : ''}`, {
        description: template?.description ?? '', category: template?.category ?? 'sector_fixed', amount_usd: template ? importeDecimal(template.amount_usd_cents) : '',
        recurring: template?.recurring ?? true, active: template?.active ?? true, is_provision: template?.is_provision ?? false,
    }, { method: template ? 'PUT' : 'POST' });
}

function abrirCuentaBancaria() {
    abrirDialogo('bank', 'Agregar cuenta bancaria', '/api/banks', { name: '', opening_balance_bs: '0.00' });
}

function abrirFondo() {
    abrirDialogo('fund', 'Registrar apertura de fondo', '/api/funds/opening', { fund: 'reserve', amount_usd: '', date: fechaLocal() });
}

function abrirAdjunto(item) {
    attachmentFile.value = null;
    abrirDialogo('attachment', `Comprobante · ${item.description}`, `/api/items/${item.id}/attachment`, {}, { submitLabel: 'Guardar comprobante' });
}

function abrirTasa() {
    abrirDialogo('rate', 'Registrar tasa de cambio', '/api/rates', { date: fechaLocal(), rate: '', reason: '' });
}

function abrirConfiguracion() {
    gmailMessage.value = '';
    gmailError.value = '';
    copiedRedirectUri.value = false;
    showGmailGuide.value = false;
    gmailCredentialErrors.value = {};
    gmailCredentials.client_id = '';
    gmailCredentials.client_secret = '';
    testEmailRecipient.value = workspace.settings.contact_email || workspace.gmail?.email || user.value?.email || '';
    abrirDialogo('settings', 'Configuración del condominio', '/api/settings', {
        condominium_name: workspace.settings.condominium_name ?? '', rif: workspace.settings.rif ?? '',
        units_count: workspace.settings.units_count,
        contact_email: workspace.settings.contact_email ?? '', bank_instructions: workspace.settings.bank_instructions ?? '',
        notes: workspace.settings.notes ?? '',
        demo: Boolean(workspace.settings.demo),
    }, { method: 'PUT', wide: true });
}

async function copiarUriRedireccion() {
    const uri = workspace.gmail?.redirect_uri;
    if (!uri) return;
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(uri);
        } else if (redirectUriInputRef.value instanceof HTMLInputElement) {
            redirectUriInputRef.value.select();
            document.execCommand('copy');
        }
        copiedRedirectUri.value = true;
        setTimeout(() => { copiedRedirectUri.value = false; }, 2500);
    } catch {
        redirectUriInputRef.value?.select();
    }
}

async function guardarCredencialesGmail() {
    if (gmailBusy.value) return;
    gmailBusy.value = true;
    gmailMessage.value = '';
    gmailError.value = '';
    gmailCredentialErrors.value = {};
    try {
        const result = await api('/api/gmail/credentials', {
            method: 'PUT',
            body: { client_id: gmailCredentials.client_id, client_secret: gmailCredentials.client_secret || null },
        });
        workspace.gmail = result.gmail;
        workspace.mail_mode = result.mail_mode;
        gmailCredentials.client_id = '';
        gmailCredentials.client_secret = '';
        gmailMessage.value = result.message;
    } catch (failure) {
        gmailCredentialErrors.value = failure.errors ?? {};
        gmailError.value = Object.values(failure.errors ?? {}).flat().join(' ') || failure.message;
    } finally {
        gmailBusy.value = false;
    }
}

async function desconectarGmail() {
    if (gmailBusy.value) return;
    gmailBusy.value = true;
    gmailMessage.value = '';
    gmailError.value = '';
    try {
        const result = await api('/api/gmail', { method: 'DELETE' });
        workspace.gmail = result.gmail;
        workspace.mail_mode = result.mail_mode;
        gmailMessage.value = result.message;
    } catch (failure) {
        gmailError.value = failure.message;
    } finally {
        gmailBusy.value = false;
    }
}

async function enviarCorreoPrueba() {
    if (gmailBusy.value) return;
    gmailBusy.value = true;
    gmailMessage.value = '';
    gmailError.value = '';
    try {
        const result = await api('/api/gmail/test', {
            method: 'POST',
            body: { recipient: testEmailRecipient.value || null },
        });
        gmailMessage.value = result.message;
    } catch (failure) {
        gmailError.value = Object.values(failure.errors ?? {}).flat().join(' ') || failure.message;
    } finally {
        gmailBusy.value = false;
    }
}

function abrirAuditoria() {
    abrirDialogo('audit', 'Registro de actividad', '', {}, { readonly: true, wide: true });
}

function valoresInicialesPago() {
    const storedRate = workspace.rates.find((rate) => rate.date?.slice(0, 10) === fechaLocal());
    return {
        bank_account_id: workspace.banks.find((bank) => bank.active)?.id ?? '', paid_on: fechaLocal(), amount_bs: '',
        rate: storedRate ? Number(storedRate.rate_micros) / 1000000 : '', rate_date: fechaLocal(),
        rate_source: storedRate?.source ?? '', rate_reference_date: storedRate?.reference_date ?? fechaLocal(),
        reference: '', idempotency_key: crypto.randomUUID(),
    };
}

function abrirPago(propertyId = '') {
    abrirDialogo('payment', 'Registrar transferencia recibida', '/api/payments', {
        ...valoresInicialesPago(), splits: [{ property_id: propertyId, amount_usd: '' }],
    }, { wide: true });
}

function abrirGasto() {
    abrirDialogo('expense', 'Registrar pago de un gasto', '/api/expenses', {
        ...valoresInicialesPago(), description: '', fund: 'operating', period_item_id: '',
    }, { wide: true });
}

function abrirAnulacion(kind, record) {
    abrirDialogo('void', 'Anular operación', `/api/${kind}/${record.id}/void`, { reason: '' }, { submitLabel: 'Confirmar anulación' });
}

function abrirComunicacion(period = null) {
    abrirDialogo('communication', 'Preparar correo', '/api/communications', {
        subject: period ? `Aviso de cobro · ${mostrarMes(period.month)}` : '',
        body: period ? `Estimado vecino:\n\nAdjuntamos el aviso de cobro correspondiente a ${mostrarMes(period.month)}. El pago se realiza en bolívares a la tasa BCV del día de la transferencia.` : '',
        property_ids: [], kind: period ? 'notice' : 'announcement', period_id: period?.id ?? '',
    }, { wide: true, submitLabel: 'Preparar envío' });
}

function abrirUsuario(account = null) {
    abrirDialogo('user', account ? 'Editar usuario' : 'Agregar usuario', `/api/users${account ? `/${account.id}` : ''}`, {
        name: account?.name ?? '', email: account?.email ?? '', role: account?.role ?? 'assistant', active: account?.active ?? true,
        permissions: (account?.permissions ?? []).filter((permission) => availablePermissions.value.includes(permission)), property_ids: [...(account?.property_ids ?? [])],
    }, { method: account ? 'PUT' : 'POST', wide: true, pending: account?.activation_pending, submitLabel: account ? 'Guardar' : 'Crear invitación' });
}

async function cargarPanel() {
    if (user.value?.role === 'resident') return;
    const data = await api('/api/workspace');
    const { settings, flash, ...workspaceData } = data;
    Object.assign(workspace, workspaceData);
    aplicarConfiguracion(settings);
    if (data.user) user.value = data.user;
    if (flash?.message) {
        if (flash.type === 'error') error.value = flash.message;
        else notice.value = flash.message;
    }
    if (!idPeriodoSeleccionado.value && workspace.periods.length) idPeriodoSeleccionado.value = workspace.periods[0].id;
}

async function cargarUsuarios() {
    loadingUsers.value = true;
    try {
        const data = await api('/api/users');
        accounts.value = data.users ?? [];
        availablePermissions.value = data.permissions ?? Object.keys(permissionLabels);
    } finally {
        loadingUsers.value = false;
    }
}

function fieldError(name) {
    const messages = fieldErrors.value?.[name];
    return Array.isArray(messages) ? messages[0] : (messages ?? '');
}

function cerrarMenuMovil() {
    mobileMenu.value = false;
    mobileMenuButtonRef.value?.focus();
}

function onGlobalKeydown(event) {
    if (event.key === 'Escape' && mobileMenu.value) {
        cerrarMenuMovil();
    }
}

function handleTabKeydown(event) {
    const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
    if (!keys.includes(event.key)) return;
    const tablist = event.currentTarget?.closest('[role="tablist"]');
    const tabs = tablist ? [...tablist.querySelectorAll('[role="tab"]')] : [];
    if (!tabs.length) return;
    event.preventDefault();
    const index = tabs.indexOf(event.currentTarget);
    let nextIndex = index;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
    if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
    if (event.key === 'Home') nextIndex = 0;
    if (event.key === 'End') nextIndex = tabs.length - 1;
    tabs[nextIndex]?.focus();
    tabs[nextIndex]?.click();
}

watch(mobileMenu, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});

async function refresh() {
    refreshing.value = true;
    error.value = '';
    try {
        await cargarPanel();
        if (page.value === 'users') await cargarUsuarios();
    } catch (failure) {
        error.value = failure.message;
        if (failure.status === 401) user.value = null;
    } finally {
        refreshing.value = false;
    }
}

async function navigate(id) {
    page.value = id;
    search.value = '';
    filtroInmueble.value = 'all';
    mobileMenu.value = false;
    error.value = '';
    if (id === 'documents' && !can('finance.view')) pestanaDocumentos.value = 'reports';
    if (id === 'users') {
        try { await cargarUsuarios(); } catch (failure) { error.value = failure.message; }
    }
}

async function iniciarSesion() {
    busy.value = true;
    error.value = '';
    try {
        const data = await api('/api/login', { method: 'POST', body: login });
        user.value = data.user;
        login.password = '';
        mostrarClaveAcceso.value = false;
        await cargarPanel();
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

async function cerrarSesion() {
    try {
        await api('/api/logout', { method: 'POST' });
        aplicarConfiguracion({ condominium_name: condominiumName.value });
        user.value = null;
        page.value = 'home';
        error.value = '';
        notice.value = '';
    } catch (failure) {
        error.value = failure.message;
    }
}

async function guardarDialogo() {
    busy.value = true;
    dialogError.value = '';
    fieldErrors.value = {};
    let payload = JSON.parse(JSON.stringify(form));
    if (dialog.value.kind === 'user' && payload.role === 'resident') delete payload.email;
    if (payload.ends_on === '') payload.ends_on = null;
    if (payload.period_item_id === '') delete payload.period_item_id;
    if (payload.period_id === '') delete payload.period_id;
    if (payload.service_date === '') payload.service_date = null;
    if (dialog.value.kind === 'period') {
        payload.reserve_basis_points = Math.round(Number(payload.reserve_percentage) * 100);
        delete payload.reserve_percentage;
    }
    if (dialog.value.kind === 'attachment') {
        payload = new FormData();
        payload.append('attachment', attachmentFile.value);
    }
    try {
        const result = await api(dialog.value.path, { method: dialog.value.method, body: payload });
        if (dialog.value.kind === 'settings') {
            aplicarConfiguracion(result);
            settingsChannel?.postMessage('updated');
        }
        if (dialog.value.kind === 'period') idPeriodoSeleccionado.value = result.id;
        notice.value = result.message ?? 'La información se guardó correctamente.';
        dialog.value = null;
        if (result.invitation_url) abrirDialogo('invitation', 'Invitación del residente', '', { url: result.invitation_url }, { readonly: true });
        await cargarPanel();
        if (page.value === 'users') await cargarUsuarios();
    } catch (failure) {
        if (dialog.value) {
            dialogError.value = failure.message;
            fieldErrors.value = failure.errors;
        } else {
            error.value = failure.message;
        }
    } finally {
        busy.value = false;
    }
}

function pedirConfirmacion(options) {
    confirmAction.value = { method: 'POST', confirmLabel: 'Confirmar', tone: 'primary', details: [], ...options };
}

async function ejecutarConfirmacion() {
    if (!confirmAction.value || confirming.value) return;
    confirming.value = true;
    error.value = '';
    try {
        const result = await api(confirmAction.value.path, { method: confirmAction.value.method });
        notice.value = result.message ?? 'Operación completada.';
        confirmAction.value = null;
        await cargarPanel();
    } catch (failure) {
        error.value = failure.message;
        confirmAction.value = null;
    } finally {
        confirming.value = false;
    }
}

async function ejecutarAccion(path, method = 'POST') {
    busy.value = true;
    error.value = '';
    try {
        const result = await api(path, { method });
        notice.value = result.message ?? 'Operación completada.';
        await cargarPanel();
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

async function consultarTasa() {
    dialogError.value = '';
    loadingRate.value = true;
    const requestedDate = form.paid_on;
    const currentDialog = dialog.value;
    try {
        const data = await api(`/api/rates/${requestedDate}`);
        if (requestedDate !== form.paid_on || dialog.value !== currentDialog) return;
        const rate = data.rate ?? data;
        form.rate = Number(rate.rate_micros) / 1000000;
        form.rate_date = form.paid_on;
        form.rate_source = rate.source ?? 'BCV';
        form.rate_reference_date = rate.reference_date ?? form.paid_on;
    } catch (failure) {
        if (requestedDate === form.paid_on && dialog.value === currentDialog) {
            dialogError.value = can('finance.manage') ? failure.message : 'No se pudo consultar la tasa. Reintenta o solicítala a la administración.';
        }
    } finally {
        if (requestedDate === form.paid_on && dialog.value === currentDialog) loadingRate.value = false;
    }
}

async function verEstadoCuenta(property) {
    error.value = '';
    try {
        statement.value = await api(`/api/properties/${property.id}/statement`);
        abrirDialogo('statement', `Estado de cuenta · ${property.code}`, '', { property_id: property.id }, { readonly: true, wide: true });
    } catch (failure) {
        error.value = failure.message;
    }
}

watch(() => [form.amount_bs, form.rate], () => {
    if (dialog.value?.kind === 'payment' && form.splits?.length === 1) {
        form.splits[0].amount_usd = importeDecimal(rateEquivalentCents.value);
    }
});

watch(() => [form.paid_on, dialog.value], ([date, currentDialog]) => {
    loadingRate.value = false;
    if (!date || !['payment', 'expense'].includes(currentDialog?.kind)) return;

    const storedRate = workspace.rates.find((rate) => rate.date?.slice(0, 10) === date);
    form.rate_date = date;
    form.rate = storedRate ? Number(storedRate.rate_micros) / 1000000 : '';
    form.rate_source = storedRate?.source ?? '';
    form.rate_reference_date = storedRate?.reference_date ?? date;
    if (!storedRate && date <= fechaLocal()) consultarTasa();
});

onMounted(async () => {
    window.addEventListener('keydown', onGlobalKeydown);
    window.addEventListener('focus', actualizarConfiguracion);
    document.addEventListener('visibilitychange', actualizarConfiguracion);
    if ('BroadcastChannel' in window) {
        settingsChannel = new BroadcastChannel('condominium-settings');
        settingsChannel.onmessage = actualizarConfiguracion;
    }
    if (accessPage) return;
    try {
        const data = await api('/api/me');
        user.value = data.user;
        await cargarPanel();
    } catch (failure) {
        if (failure.status !== 401) error.value = failure.message;
    } finally {
        loading.value = false;
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    window.removeEventListener('focus', actualizarConfiguracion);
    document.removeEventListener('visibilitychange', actualizarConfiguracion);
    settingsChannel?.close();
    document.body.style.overflow = '';
});
</script>

<template>
    <AccesoCuenta v-if="accessPage" :condominium-name="condominiumName" />
    <div v-else-if="loading" class="initial-loading" role="status" aria-live="polite">
        <MarcaCondominio compact />
        <span class="initial-loading-row">
            <LoaderCircle class="spin" :size="20" aria-hidden="true" />
            <span>Cargando el condominio…</span>
        </span>
    </div>
    <main v-else-if="!user" class="login-screen">
        <section class="login-intro">
            <MarcaCondominio href="/" size="lg" :label="condominiumName" />
            <div class="login-message">
                <h1>
                    Una comunidad.
                    <br>
                    Todo en orden.
                </h1>
                <p>
                    La administración de tu condominio, en un solo lugar.
                </p>
                <IlustracionTerrazas />
            </div>
            <p class="login-footer">
                Gestión del condominio
            </p>
        </section>
        <section class="login-form-panel">
            <form class="login-form" :aria-busy="busy || undefined" @submit.prevent="iniciarSesion">
                <h2>
                    Bienvenido de nuevo
                </h2>
                <p class="muted">
                    Ingresa con tu cuenta para continuar.
                </p>
                <div v-if="error" class="alert error" role="alert">
                    <AlertCircle :size="18" aria-hidden="true" />
                    <span class="alert-content">{{ error }}</span>
                </div>
                <label>
                    Correo electrónico
                    <input
                        v-model="login.email"
                        type="email"
                        autocomplete="username"
                        required
                        placeholder="nombre@correo.com"
                    />
                </label>
                <label>
                    Contraseña
                    <div class="password-field">
                        <input
                            v-model="login.password"
                            :type="mostrarClaveAcceso ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                            placeholder="Ingresa tu contraseña"
                        />
                        <button
                            type="button"
                            class="icon-button password-toggle"
                            :aria-label="mostrarClaveAcceso ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                            :aria-pressed="String(mostrarClaveAcceso)"
                            @click="mostrarClaveAcceso = !mostrarClaveAcceso"
                        >
                            <EyeOff v-if="mostrarClaveAcceso" :size="17" aria-hidden="true" />
                            <Eye v-else :size="17" aria-hidden="true" />
                        </button>
                    </div>
                </label>
                <label class="checkbox-label">
                    <input v-model="login.remember" type="checkbox" />
                    Mantener la sesión iniciada
                </label>
                <button type="submit" class="button primary login-submit" :aria-busy="busy || undefined" :disabled="busy">
                    <LoaderCircle v-if="busy" class="spin" :size="18" aria-hidden="true" />
                    {{ busy ? 'Ingresando…' : 'Iniciar sesión' }}
                    <ArrowRight v-if="!busy" :size="18" aria-hidden="true" />
                </button>
                <p class="login-help">
                    <ShieldCheck :size="16" aria-hidden="true" />
                    <a href="/acceso">Recuperar mi contraseña</a>
                </p>
            </form>
        </section>
    </main>
    <PortalResidente v-else-if="user.role === 'resident'" :user="user" :condominium-name="condominiumName"
        :bank-instructions="workspace.settings.bank_instructions" :session-error="error" @settings="aplicarConfiguracion" @logout="cerrarSesion" />
    <div v-else class="app-shell">
        <a href="#workspace-main" class="skip-link">Ir al contenido principal</a>
        <button v-if="mobileMenu" type="button" class="menu-overlay" aria-label="Cerrar menú" @click="cerrarMenuMovil">
        </button>
        <aside id="app-sidebar" class="sidebar" :class="{ 'is-open': mobileMenu }">
            <div class="sidebar-header">
                <MarcaCondominio href="#" :label="condominiumName" @click.prevent="navigate('home')" />
                <button
                    type="button"
                    class="icon-button sidebar-close-button"
                    aria-label="Cerrar menú"
                    @click="cerrarMenuMovil"
                >
                    <X :size="20" aria-hidden="true" />
                </button>
            </div>
            <div class="sidebar-context">
                <span class="context-dot" aria-hidden="true">
                </span>
                Administración
            </div>
            <nav aria-label="Navegación principal">
                <button
                    v-for="item in visibleNavigation"
                    :key="item.id"
                    type="button"
                    class="nav-item"
                    :class="{ active: page === item.id }"
                    :aria-current="page === item.id ? 'page' : undefined"
                    @click="navigate(item.id)"
                >
                    <component :is="item.icon" :size="19" aria-hidden="true" />
                    <span>
                        {{ item.label }}
                    </span>
                    <template v-if="item.id === 'periods' && workspace.periods.some(period => period.status === 'draft')">
                        <span class="nav-dot" aria-hidden="true"></span>
                        <span class="sr-only"> — hay períodos en borrador</span>
                    </template>
                </button>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-note">
                    <Leaf :size="18" aria-hidden="true" />
                    <span>
                        Transparencia para
                        <br>
                        nuestra comunidad.
                    </span>
                </div>
                <div class="account">
                    <span class="avatar" aria-hidden="true">
                        {{ user.name.slice(0, 1) }}
                    </span>
                    <div>
                        <strong>
                            {{ user.name }}
                        </strong>
                        <small>
                            {{ roleLabels[user.role] }}
                        </small>
                        <a href="/acceso/clave">Cambiar contraseña</a>
                    </div>
                    <button type="button" class="logout-button" aria-label="Cerrar sesión" @click="cerrarSesion">
                        <LogOut :size="18" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </aside>
        <div class="main-shell">
            <header class="topbar">
                <div class="topbar-location">
                    <button
                        ref="mobileMenuButtonRef"
                        type="button"
                        class="icon-button mobile-menu-button"
                        aria-label="Abrir menú"
                        :aria-expanded="String(mobileMenu)"
                        aria-controls="app-sidebar"
                        @click="mobileMenu = true"
                    >
                        <Menu :size="22" aria-hidden="true" />
                    </button>
                    <span class="topbar-condominium" :title="condominiumName">
                        {{ condominiumName }}
                    </span>
                    <span class="breadcrumb-divider" aria-hidden="true">
                        /
                    </span>
                    <strong>
                        {{ currentNavigation.label }}
                    </strong>
                </div>
                    <div class="topbar-actions">
                        <span v-if="workspace.settings.demo" class="badge yellow">Demostración</span>
                    <button
                        v-if="can('settings.manage')"
                        type="button"
                        class="icon-button"
                        aria-label="Configuración del condominio"
                        @click="abrirConfiguracion"
                    >
                        <Settings :size="18" aria-hidden="true" />
                    </button>
                    <span class="today">
                        {{ currentDateLabel }}
                    </span>
                    <button
                        type="button"
                        class="icon-button"
                        aria-label="Actualizar datos"
                        :aria-busy="refreshing || undefined"
                        :disabled="refreshing"
                        @click="refresh"
                    >
                        <RefreshCw :size="18" :class="{ spin: refreshing }" aria-hidden="true" />
                    </button>
                </div>
            </header>
            <main id="workspace-main" tabindex="-1" class="workspace" :aria-busy="refreshing || undefined">
                <div v-if="error" class="alert error" role="alert">
                    <AlertCircle :size="18" aria-hidden="true" />
                    <span class="alert-content">{{ error }}</span>
                    <button type="button" class="icon-button" aria-label="Cerrar aviso" @click="error = ''">
                        <X :size="16" aria-hidden="true" />
                    </button>
                </div>
                <div v-if="notice" class="alert success" role="status">
                    <Check :size="18" aria-hidden="true" />
                    <span class="alert-content">{{ notice }}</span>
                    <button type="button" class="icon-button" aria-label="Cerrar confirmación" @click="notice = ''">
                        <X :size="16" aria-hidden="true" />
                    </button>
                </div>
                <template v-if="page === 'home'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                TU CONDOMINIO, AL DÍA
                            </p>
                            <h1>
                                Resumen del condominio
                            </h1>
                            <p class="muted">
                                Una mirada a las cuentas y la actividad de la comunidad.
                            </p>
                        </div>
                        <button v-if="can('payments.manage')" type="button" class="button primary" @click="abrirPago()">
                            <Plus :size="18" aria-hidden="true" />
                            Registrar pago
                        </button>
                    </div>
                    <div v-if="can('payments.view') && cantidadReportesPendientes > 0" class="action-banner" role="status">
                        <div class="action-banner-body">
                            <Clock :size="20" aria-hidden="true" />
                            <div>
                                <strong>
                                    {{ cantidadReportesPendientes === 1 ? '1 transferencia por verificar' : `${cantidadReportesPendientes} transferencias por verificar` }}
                                </strong>
                                <span>Revisa los comprobantes reportados por los residentes para acreditar los abonos.</span>
                            </div>
                        </div>
                        <button type="button" class="button secondary small-button" @click="navigate('payments')">
                            Revisar pagos
                            <ArrowRight :size="15" aria-hidden="true" />
                        </button>
                    </div>
                    <section class="stats-grid" aria-label="Resumen financiero">
                        <article v-if="can('treasury.view')" class="stat-card accent">
                            <div class="stat-top">
                                <span>
                                    Dinero en bancos
                                </span>
                                <Wallet :size="19" aria-hidden="true" />
                            </div>
                            <strong>
                                {{ formatearImporte(workspace.dashboard.bank_bs_cents, 'VES') }}
                            </strong>
                            <p>
                                Saldo registrado en las cuentas
                            </p>
                        </article>
                        <article v-if="can('finance.view')" class="stat-card">
                            <div class="stat-top">
                                <span>
                                    Por cobrar
                                </span>
                                <ArrowDownLeft :size="19" aria-hidden="true" />
                            </div>
                            <strong>
                                {{ formatearImporte(workspace.dashboard.receivable_usd_cents) }}
                            </strong>
                            <p>
                                Deuda pendiente de los inmuebles
                            </p>
                        </article>
                        <article v-if="can('treasury.view')" class="stat-card">
                            <div class="stat-top">
                                <span>
                                    Fondo de reserva
                                </span>
                                <ShieldCheck :size="19" aria-hidden="true" />
                            </div>
                            <strong>
                                {{ formatearImporte(workspace.dashboard.reserve_usd_cents) }}
                            </strong>
                            <p>
                                Reserva cobrada disponible
                            </p>
                        </article>
                        <article v-if="can('finance.view')" class="stat-card">
                            <div class="stat-top">
                                <span>
                                    Saldos a favor
                                </span>
                                <Banknote :size="19" aria-hidden="true" />
                            </div>
                            <strong>
                                {{ formatearImporte(workspace.dashboard.credits_usd_cents) }}
                            </strong>
                            <p>
                                Anticipos de los propietarios
                            </p>
                        </article>
                    </section>
                    <div class="dashboard-columns" :class="{ single: !can('treasury.view') }">
                        <section v-if="can('treasury.view')" class="panel">
                            <div class="panel-heading">
                                <h2>
                                    Movimiento del mes
                                </h2>
                                <span class="muted small">
                                    {{ mostrarMes(fechaLocal()) }}
                                </span>
                            </div>
                            <div class="cash-flow">
                                <div class="cash-row">
                                    <div>
                                        <span class="legend-dot incoming" aria-hidden="true">
                                        </span>
                                        Cobrado
                                        <strong>
                                            {{ formatearImporte(workspace.dashboard.collected_month_bs_cents, 'VES') }}
                                        </strong>
                                    </div>
                                    <div
                                        class="bar-track"
                                        role="progressbar"
                                        aria-label="Cobrado del mes"
                                        :aria-valuenow="Math.round(Number(workspace.dashboard.collected_month_bs_cents || 0) / maximumCashFlow * 100)"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    >
                                        <div
                                            class="bar incoming"
                                            :style="{ width: `${Number(workspace.dashboard.collected_month_bs_cents || 0) / maximumCashFlow * 100}%` }"
                                        >
                                        </div>
                                    </div>
                                </div>
                                <div class="cash-row">
                                    <div>
                                        <span class="legend-dot outgoing" aria-hidden="true">
                                        </span>
                                        Pagado
                                        <strong>
                                            {{ formatearImporte(workspace.dashboard.spent_month_bs_cents, 'VES') }}
                                        </strong>
                                    </div>
                                    <div
                                        class="bar-track"
                                        role="progressbar"
                                        aria-label="Pagado del mes"
                                        :aria-valuenow="Math.round(Number(workspace.dashboard.spent_month_bs_cents || 0) / maximumCashFlow * 100)"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    >
                                        <div
                                            class="bar outgoing"
                                            :style="{ width: `${Number(workspace.dashboard.spent_month_bs_cents || 0) / maximumCashFlow * 100}%` }"
                                        >
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p class="panel-footnote">
                                Transferencias y gastos confirmados durante el mes.
                            </p>
                        </section>
                        <section class="panel">
                            <div class="panel-heading">
                                <h2>
                                    La comunidad
                                </h2>
                                <Building2 :size="19" class="muted" aria-hidden="true" />
                            </div>
                            <div class="community-summary">
                                <div>
                                    <strong>
                                        {{ workspace.properties.filter(property => property.active).length }}
                                    </strong>
                                    <span>
                                        Inmuebles activos
                                    </span>
                                </div>
                                <div>
                                    <strong>
                                        {{ workspace.people.length }}
                                    </strong>
                                    <span>
                                        Personas registradas
                                    </span>
                                </div>
                                <div>
                                    <strong>
                                        {{ workspace.properties.filter(property => property.occupancy_status === 'rented').length }}
                                    </strong>
                                    <span>
                                        Inmuebles alquilados
                                    </span>
                                </div>
                            </div>
                            <div v-if="can('finance.view') && estadisticasSolvencia.active > 0" class="solvency-meter">
                                <div class="solvency-bar-header">
                                    <span>Tasa de solvencia del sector</span>
                                    <strong>{{ estadisticasSolvencia.rate }} % al día</strong>
                                </div>
                                <div
                                    class="bar-track"
                                    role="progressbar"
                                    aria-label="Inmuebles solventes"
                                    :aria-valuenow="estadisticasSolvencia.rate"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                >
                                    <div class="bar incoming" :style="{ width: `${estadisticasSolvencia.rate}%` }"></div>
                                </div>
                                <p class="solvency-subtext">
                                    {{ estadisticasSolvencia.solvent }} al día · {{ estadisticasSolvencia.withDebt }} con saldo pendiente
                                </p>
                            </div>
                            <button
                                v-if="can('community.view')"
                                type="button"
                                class="text-button"
                                @click="navigate('community')"
                            >
                                Consultar comunidad
                                <ArrowRight :size="16" aria-hidden="true" />
                            </button>
                        </section>
                    </div>
                    <section v-if="can('payments.view') || can('treasury.view')" class="panel">
                        <div class="panel-heading">
                            <h2>
                                Últimos movimientos
                            </h2>
                            <button v-if="can('treasury.view')" type="button" class="text-button" @click="navigate('treasury')">
                                Ver movimientos
                                <ArrowRight :size="16" aria-hidden="true" />
                            </button>
                        </div>
                        <div v-if="movimientosRecientes.length" class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Concepto
                                        </th>
                                        <th>
                                            Fecha
                                        </th>
                                        <th>
                                            Cuenta
                                        </th>
                                        <th>
                                            Estado
                                        </th>
                                        <th class="numeric">
                                            Monto
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="movement in movimientosRecientes"
                                        :key="`${movement.type}-${movement.id}`"
                                    >
                                        <td>
                                            <div class="movement-description">
                                                <span class="movement-icon" :class="movement.direction" aria-hidden="true">
                                                    <ArrowDownLeft v-if="movement.direction === 'in'" :size="17" />
                                                    <ArrowUpRight v-else :size="17" />
                                                </span>
                                                {{ movement.label }}
                                            </div>
                                        </td>
                                        <td>
                                            {{ mostrarFecha(movement.paid_on) }}
                                        </td>
                                        <td>
                                            {{ nombreBanco(movement.bank_account_id) }}
                                        </td>
                                        <td>
                                            <span
                                                class="badge"
                                                :class="movement.status === 'void' || movement.status === 'voided' ? 'neutral' : 'green'"
                                            >
                                                {{ ['void', 'voided'].includes(movement.status) ? 'Anulado' : 'Confirmado' }}
                                            </span>
                                        </td>
                                        <td
                                            class="numeric"
                                            :class="movement.direction === 'out' ? 'amount-due' : 'amount-credit'"
                                        >
                                            {{ movement.direction === 'out' ? '−' : '+' }}
                                            {{ formatearImporte(movement.amount_bs_cents, 'VES') }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="empty-state">
                            <Wallet :size="30" aria-hidden="true" />
                            <h3>
                                Todavía no hay movimientos
                            </h3>
                            <p>
                                Los pagos y gastos registrados aparecerán aquí.
                            </p>
                        </div>
                    </section>
                </template>
                <template v-if="page === 'community'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                {{ condominiumName }}
                            </p>
                            <h1>
                                Comunidad
                            </h1>
                            <p class="muted">
                                Inmuebles, propietarios y personas que habitan el sector.
                            </p>
                        </div>
                        <div v-if="can('community.manage')" class="button-row">
                            <button
                                v-if="pestanaComunidad === 'properties'"
                                type="button"
                                class="button primary"
                                @click="abrirInmueble()"
                            >
                                <Plus :size="18" aria-hidden="true" />
                                Agregar inmueble
                            </button>
                            <button v-if="pestanaComunidad === 'people'" type="button" class="button primary" @click="abrirPersona()">
                                <Plus :size="18" aria-hidden="true" />
                                Agregar persona
                            </button>
                            <button
                                v-if="pestanaComunidad === 'census'"
                                type="button"
                                class="button primary"
                                @click="abrirOcupacion()"
                            >
                                <Plus :size="18" aria-hidden="true" />
                                Vincular persona
                            </button>
                        </div>
                    </div>
                    <div class="section-toolbar">
                        <div class="tabs" role="tablist" aria-label="Secciones de comunidad">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="String(pestanaComunidad === 'properties')"
                                :class="{ active: pestanaComunidad === 'properties' }"
                                @click="pestanaComunidad = 'properties'"
                                @keydown="handleTabKeydown"
                            >
                                Inmuebles
                                <span>
                                    {{ workspace.properties.length }}
                                </span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="String(pestanaComunidad === 'people')"
                                :class="{ active: pestanaComunidad === 'people' }"
                                @click="pestanaComunidad = 'people'"
                                @keydown="handleTabKeydown"
                            >
                                Personas
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="String(pestanaComunidad === 'census')"
                                :class="{ active: pestanaComunidad === 'census' }"
                                @click="pestanaComunidad = 'census'"
                                @keydown="handleTabKeydown"
                            >
                                Censo e historial
                            </button>
                        </div>
                        <div v-if="pestanaComunidad !== 'census'" class="search-input">
                            <Search :size="17" aria-hidden="true" />
                            <input
                                v-model="search"
                                type="search"
                                :placeholder="pestanaComunidad === 'properties' ? 'Buscar TH o persona' : 'Buscar nombre o identificación'"
                                aria-label="Buscar en la comunidad"
                            />
                            <button
                                v-if="search"
                                type="button"
                                class="icon-button search-clear"
                                aria-label="Limpiar búsqueda"
                                @click="search = ''"
                            >
                                <X :size="15" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                    <section class="panel">
                        <div v-if="pestanaComunidad === 'properties'" class="filter-toolbar">
                            <div class="filter-chips" role="group" aria-label="Filtrar inmuebles">
                                <button type="button" class="filter-chip" :class="{ active: filtroInmueble === 'all' }" @click="filtroInmueble = 'all'">
                                    Todos <span class="filter-chip-count">{{ conteosPorFiltroInmueble.all }}</span>
                                </button>
                                <button v-if="can('finance.view')" type="button" class="filter-chip" :class="{ active: filtroInmueble === 'debt' }" @click="filtroInmueble = 'debt'">
                                    Con deuda <span class="filter-chip-count">{{ conteosPorFiltroInmueble.debt }}</span>
                                </button>
                                <button v-if="can('finance.view')" type="button" class="filter-chip" :class="{ active: filtroInmueble === 'solvent' }" @click="filtroInmueble = 'solvent'">
                                    Solventes <span class="filter-chip-count">{{ conteosPorFiltroInmueble.solvent }}</span>
                                </button>
                                <button type="button" class="filter-chip" :class="{ active: filtroInmueble === 'rented' }" @click="filtroInmueble = 'rented'">
                                    Alquilados <span class="filter-chip-count">{{ conteosPorFiltroInmueble.rented }}</span>
                                </button>
                                <button v-if="conteosPorFiltroInmueble.inactive" type="button" class="filter-chip" :class="{ active: filtroInmueble === 'inactive' }" @click="filtroInmueble = 'inactive'">
                                    Inactivos <span class="filter-chip-count">{{ conteosPorFiltroInmueble.inactive }}</span>
                                </button>
                            </div>
                            <div class="filter-controls">
                                <span class="filter-meta">Mostrando {{ inmueblesFiltrados.length }} de {{ workspace.properties.length }}</span>
                                <select v-if="can('finance.view')" v-model="ordenInmuebles" class="sort-select" aria-label="Ordenar inmuebles">
                                    <option value="code">Orden: Código TH</option>
                                    <option value="debt_desc">Orden: Mayor deuda</option>
                                    <option value="credit_desc">Orden: Mayor saldo a favor</option>
                                </select>
                            </div>
                        </div>
                        <div v-if="pestanaComunidad === 'properties'" class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Inmueble
                                        </th>
                                        <th>
                                            Propietario
                                        </th>
                                        <th>
                                            Ocupación
                                        </th>
                                        <th>
                                            Estado
                                        </th>
                                        <th v-if="can('finance.view')" class="numeric">
                                            Saldo USD
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="property in inmueblesFiltrados" :key="property.id">
                                        <td>
                                            <strong class="property-code">
                                                {{ property.code }}
                                            </strong>
                                        </td>
                                        <td>
                                            {{ ocupantesDe(property.id, 'owner') }}
                                        </td>
                                        <td>
                                            {{ occupancyLabels[property.occupancy_status] ?? property.occupancy_status }}
                                        </td>
                                        <td>
                                            <span class="badge" :class="property.active ? 'green' : 'neutral'">
                                                {{ property.active ? 'Activo' : 'Inactivo' }}
                                            </span>
                                        </td>
                                        <td v-if="can('finance.view')" class="numeric">
                                            <span
                                                :class="saldoDe(property) > 0 ? 'amount-due' : saldoDe(property) < 0 ? 'amount-credit' : 'amount-settled'"
                                            >
                                                {{ formatearImporte(Math.abs(saldoDe(property))) }}
                                            </span>
                                            <small v-if="saldoDe(property) < 0" class="cell-subtext">
                                                A favor
                                            </small>
                                            <small v-else-if="saldoDe(property) === 0" class="cell-subtext">
                                                Al día
                                            </small>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('finance.view')"
                                                    type="button"
                                                    class="text-button"
                                                    @click="verEstadoCuenta(property)"
                                                >
                                                    Ver cuenta
                                                </button>
                                                <button
                                                    v-if="can('community.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    :aria-label="`Editar ${property.code}`"
                                                    @click="abrirInmueble(property)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                                <button
                                                    v-if="can('finance.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    :aria-label="`Saldo inicial de ${property.code}`"
                                                    title="Saldo inicial"
                                                    @click="abrirSaldoInicial(property)"
                                                >
                                                    <Banknote :size="17" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!inmueblesFiltrados.length">
                                        <td :colspan="can('finance.view') ? 6 : 5" class="empty-cell">
                                            <div class="empty-inline">
                                                <span v-if="workspace.properties.length">
                                                    No hay inmuebles que coincidan con los filtros actuales.
                                                </span>
                                                <span v-else>
                                                    Todavía no hay inmuebles registrados en este sector.
                                                </span>
                                                <button
                                                    v-if="workspace.properties.length && (search || filtroInmueble !== 'all')"
                                                    type="button"
                                                    class="button secondary small-button"
                                                    @click="search = ''; filtroInmueble = 'all'"
                                                >
                                                    Limpiar filtros
                                                </button>
                                                <button
                                                    v-else-if="!workspace.properties.length && can('community.manage')"
                                                    type="button"
                                                    class="button primary small-button"
                                                    @click="abrirInmueble()"
                                                >
                                                    Agregar inmueble
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="pestanaComunidad === 'people'" class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Nombre
                                        </th>
                                        <th>
                                            Identificación
                                        </th>
                                        <th>
                                            Correo
                                        </th>
                                        <th>
                                            Teléfono
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="person in personasFiltradas" :key="person.id">
                                        <td>
                                            <strong>
                                                {{ person.name }}
                                            </strong>
                                        </td>
                                        <td>
                                            {{ person.identity_number || '—' }}
                                        </td>
                                        <td>
                                            {{ person.email || '—' }}
                                        </td>
                                        <td>
                                            {{ person.phone || '—' }}
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('community.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    :aria-label="`Editar ${person.name}`"
                                                    @click="abrirPersona(person)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!personasFiltradas.length">
                                        <td colspan="5" class="empty-cell">
                                            <div class="empty-inline">
                                                <span v-if="workspace.people.length">
                                                    No hay personas que coincidan con «{{ search }}».
                                                </span>
                                                <span v-else>
                                                    Agrega las personas de la comunidad para vincularlas con sus inmuebles.
                                                </span>
                                                <button
                                                    v-if="workspace.people.length && search"
                                                    type="button"
                                                    class="button secondary small-button"
                                                    @click="search = ''"
                                                >
                                                    Limpiar búsqueda
                                                </button>
                                                <button
                                                    v-else-if="!workspace.people.length && can('community.manage')"
                                                    type="button"
                                                    class="button primary small-button"
                                                    @click="abrirPersona()"
                                                >
                                                    Agregar persona
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="pestanaComunidad === 'census'" class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Persona
                                        </th>
                                        <th>
                                            Inmueble
                                        </th>
                                        <th>
                                            Relación
                                        </th>
                                        <th>
                                            Desde
                                        </th>
                                        <th>
                                            Hasta
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="occupancy in workspace.occupancies" :key="occupancy.id">
                                        <td>
                                            <strong>
                                                {{ nombrePersona(occupancy.person_id) }}
                                            </strong>
                                        </td>
                                        <td>
                                            {{ codigoInmueble(occupancy.property_id) }}
                                        </td>
                                        <td>
                                            {{ relationshipLabels[occupancy.relationship] }}{{ occupancy.payment_responsible ? ' · A cargo del pago' : '' }}
                                        </td>
                                        <td>
                                            {{ mostrarFecha(occupancy.starts_on) }}
                                        </td>
                                        <td>
                                            <span v-if="!occupancy.ends_on" class="badge green">
                                                Actual
                                            </span>
                                            <span v-else>
                                                {{ mostrarFecha(occupancy.ends_on) }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('community.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    aria-label="Editar relación"
                                                    @click="abrirOcupacion(occupancy)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!workspace.occupancies.length">
                                        <td colspan="6" class="empty-cell">
                                            Vincula propietarios, inquilinos y residentes con sus inmuebles.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </template>
                <template v-if="page === 'periods'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                CUOTAS Y COBRANZA
                            </p>
                            <h1>
                                Anticipos mensuales
                            </h1>
                            <p class="muted">
                                Prepara los conceptos del mes y revisa el reparto antes de emitir.
                            </p>
                        </div>
                        <button v-if="can('finance.manage')" type="button" class="button primary" @click="abrirPeriodo()">
                            <Plus :size="18" aria-hidden="true" />
                            Nuevo período
                        </button>
                    </div>
                    <div v-if="workspace.periods.length" class="period-selector">
                        <label>
                            Período
                            <select v-model="idPeriodoSeleccionado">
                                <option v-for="period in workspace.periods" :key="period.id" :value="period.id">
                                    {{ mostrarMes(period.month) }}
                                    ·
                                    {{ period.status === 'draft' ? 'Borrador' : 'Emitido' }}
                                </option>
                            </select>
                        </label>
                        <span
                            v-if="periodoSeleccionado"
                            class="badge"
                            :class="periodoSeleccionado.status === 'draft' ? 'yellow' : 'green'"
                        >
                            {{ periodoSeleccionado.status === 'draft' ? 'Borrador editable' : 'Cuotas emitidas' }}
                        </span>
                    </div>
                    <template v-if="periodoSeleccionado">
                        <div class="stats-grid period-stats">
                            <article class="stat-card">
                                <div class="stat-top">
                                    <span>
                                        Base distribuible
                                    </span>
                                </div>
                                <strong>
                                    {{ formatearImporte(resumenPeriodo.net_usd_cents) }}
                                </strong>
                            </article>
                            <article class="stat-card">
                                <div class="stat-top">
                                    <span>
                                        Reserva ·
                                        {{ periodoSeleccionado.reserve_basis_points / 100 }}
                                        %
                                    </span>
                                </div>
                                <strong>
                                    {{ formatearImporte(resumenPeriodo.reserve_usd_cents) }}
                                </strong>
                            </article>
                            <article class="stat-card accent">
                                <div class="stat-top">
                                    <span>
                                        Alícuota por TH
                                    </span>
                                </div>
                                <strong>
                                    {{ formatearImporte(resumenPeriodo.unit_charge_usd_cents) }}
                                </strong>
                            </article>
                        </div>
                        <section class="panel">
                            <div class="panel-heading">
                                <h2>
                                    Conceptos de
                                    {{ mostrarMes(periodoSeleccionado.month) }}
                                </h2>
                                <div
                                    v-if="periodoSeleccionado.status === 'draft' && can('finance.manage')"
                                    class="button-row"
                                >
                                    <button
                                        type="button"
                                        class="button secondary small-button"
                                        :disabled="busy"
                                        @click="ejecutarAccion(`/api/periods/${periodoSeleccionado.id}/load-recurring`)"
                                    >
                                        <RefreshCw :size="15" aria-hidden="true" />
                                        Cargar habituales
                                    </button>
                                    <button type="button" class="button primary small-button" @click="abrirPartida()">
                                        <Plus :size="16" aria-hidden="true" />
                                        Agregar concepto
                                    </button>
                                </div>
                            </div>
                            <div v-for="(label, category) in categories" :key="category" class="expense-category">
                                <h3>
                                    {{ label }}
                                </h3>
                                <div class="table-scroll">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>
                                                    Concepto
                                                </th>
                                                <th class="numeric">
                                                    Total USD
                                                </th>
                                                <th class="numeric">
                                                    Por TH USD
                                                </th>
                                                <th
                                                    v-if="periodoSeleccionado.status === 'draft' && can('finance.manage')"
                                                >
                                                    <span class="sr-only">
                                                        Acciones
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="item in partidasPeriodo.filter(item => item.category === category)"
                                                :key="item.id"
                                            >
                                                <td>
                                                    {{ item.description }}
                                                    <small v-if="item.service_date" class="cell-subtext">
                                                        Servicio ·
                                                        {{ mostrarFecha(item.service_date) }}
                                                    </small>
                                                    <a
                                                        v-if="item.attachment_name && can('finance.manage')"
                                                        :href="`/api/items/${item.id}/attachment`"
                                                        target="_blank"
                                                        rel="noopener"
                                                        class="text-button"
                                                    >
                                                        <Paperclip :size="13" />
                                                        {{ item.attachment_name }}
                                                    </a>
                                                    <span
                                                        v-if="item.is_provision"
                                                        class="badge neutral inline-badge"
                                                    >
                                                        Provisión
                                                    </span>
                                                </td>
                                                <td
                                                    class="numeric"
                                                    :class="{ 'amount-credit': item.amount_usd_cents < 0 }"
                                                >
                                                    {{ formatearImporte(item.amount_usd_cents) }}
                                                </td>
                                                <td class="numeric muted">
                                                    {{ formatearImporte(Number(item.amount_usd_cents) / resumenPeriodo.units_count) }}
                                                </td>
                                                <td
                                                    v-if="periodoSeleccionado.status === 'draft' && can('finance.manage')"
                                                >
                                                    <div class="row-actions">
                                                        <button
                                                            type="button"
                                                            class="icon-button"
                                                            aria-label="Adjuntar comprobante"
                                                            @click="abrirAdjunto(item)"
                                                        >
                                                            <Paperclip :size="15" aria-hidden="true" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="icon-button"
                                                            aria-label="Editar concepto"
                                                            @click="abrirPartida(item)"
                                                        >
                                                            <Pencil :size="15" aria-hidden="true" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="icon-button"
                                                            aria-label="Eliminar concepto"
                                                            :disabled="busy || confirming"
                                                            @click="pedirConfirmacion({
                                                                title: 'Retirar concepto del borrador',
                                                                description: 'Este concepto dejará de incluirse en el cálculo del período actual.',
                                                                details: [
                                                                    { label: 'Concepto', value: item.description },
                                                                    { label: 'Categoría', value: categories[item.category] },
                                                                    { label: 'Importe', value: formatearImporte(item.amount_usd_cents) },
                                                                ],
                                                                path: `/api/items/${item.id}`,
                                                                method: 'DELETE',
                                                                confirmLabel: 'Retirar concepto',
                                                                tone: 'danger',
                                                            })"
                                                        >
                                                            <Trash2 :size="15" aria-hidden="true" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <tr v-if="!partidasPeriodo.some(item => item.category === category)">
                                                <td
                                                    :colspan="periodoSeleccionado.status === 'draft' ? 4 : 3"
                                                    class="muted empty-category"
                                                >
                                                    Sin conceptos en esta categoría.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="period-total">
                                <div>
                                    <span>
                                        Total del período
                                    </span>
                                    <strong>
                                        {{ formatearImporte(resumenPeriodo.total_usd_cents) }}
                                    </strong>
                                    <small class="muted">
                                        Ajuste de redondeo ·
                                        {{ formatearImporte(resumenPeriodo.rounding_adjustment_usd_cents) }}
                                    </small>
                                </div>
                                <div class="button-row">
                                    <button
                                        v-if="periodoSeleccionado.status === 'draft' && can('finance.manage')"
                                        type="button"
                                        class="button primary"
                                        :aria-busy="busy || confirming || undefined"
                                        :disabled="busy || confirming"
                                        @click="pedirConfirmacion({
                                            title: `Publicar anticipo · ${mostrarMes(periodoSeleccionado.month)}`,
                                            description: `Se generarán las cuotas individuales para los ${resumenPeriodo.units_count} inmuebles y el período pasará a estado emitido.`,
                                            details: [
                                                { label: 'Base distribuible', value: formatearImporte(resumenPeriodo.net_usd_cents) },
                                                { label: 'Fondo de reserva', value: formatearImporte(resumenPeriodo.reserve_usd_cents) },
                                                { label: 'Total del período', value: formatearImporte(resumenPeriodo.total_usd_cents) },
                                                { label: 'Alícuota por TH', value: formatearImporte(resumenPeriodo.unit_charge_usd_cents) },
                                            ],
                                            path: `/api/periods/${periodoSeleccionado.id}/issue`,
                                            method: 'POST',
                                            confirmLabel: 'Confirmar emisión',
                                            tone: 'primary',
                                        })"
                                    >
                                        <Send :size="17" aria-hidden="true" />
                                        Publicar anticipo
                                    </button>
                                    <button
                                        v-else-if="can('reports.view')"
                                        type="button"
                                        class="button secondary"
                                        @click="navigate('documents')"
                                    >
                                        <FileText :size="17" aria-hidden="true" />
                                        Ver avisos de cobro
                                    </button>
                                    <button
                                        v-if="periodoSeleccionado.status === 'issued' && can('communications.manage')"
                                        type="button"
                                        class="button primary"
                                        @click="abrirComunicacion(periodoSeleccionado)"
                                    >
                                        <Mail :size="17" aria-hidden="true" />
                                        Preparar correos del período
                                    </button>
                                </div>
                            </div>
                        </section>
                    </template>
                    <section v-else class="panel empty-state">
                        <CalendarDays :size="32" aria-hidden="true" />
                        <h3>
                            Prepara tu primer período
                        </h3>
                        <p>
                            Agrega los gastos y revisa las cuotas antes de emitir los avisos de cobro.
                        </p>
                        <button v-if="can('finance.manage')" type="button" class="button primary" @click="abrirPeriodo()">
                            Crear período
                        </button>
                    </section>
                </template>
                <template v-if="page === 'payments'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                INGRESOS DEL CONDOMINIO
                            </p>
                            <h1>
                                Pagos
                            </h1>
                            <p class="muted">
                                Transferencias en bolívares y su aplicación a las cuentas en dólares.
                            </p>
                        </div>
                        <button v-if="can('payments.manage')" type="button" class="button primary" @click="abrirPago()">
                            <Plus :size="18" aria-hidden="true" />
                            Registrar pago
                        </button>
                    </div>
                    <ReportesDePago :reports="workspace.submissions" :properties="workspace.properties" :banks="workspace.banks" :can-review="can('payments.manage')" @reviewed="message => { notice = message; refresh(); }" />
                    <section class="panel">
                        <div class="panel-heading">
                            <h2>Pagos acreditados y anulados</h2>
                            <span v-if="workspace.payments.length" class="filter-meta">
                                {{ pagosFiltrados.length }} de {{ workspace.payments.length }}
                            </span>
                        </div>
                        <div v-if="workspace.payments.length" class="table-filters">
                            <div class="search-input">
                                <Search :size="16" aria-hidden="true" />
                                <input v-model="filtrosPagos.search" type="search" placeholder="Buscar referencia…" aria-label="Buscar pago por referencia" />
                            </div>
                            <select v-model="filtrosPagos.bank" aria-label="Filtrar por cuenta bancaria">
                                <option value="">Todas las cuentas</option>
                                <option v-for="bank in workspace.banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                            </select>
                            <select v-model="filtrosPagos.month" aria-label="Filtrar por mes">
                                <option value="">Todos los meses</option>
                                <option v-for="month in mesesPagos" :key="month" :value="month">{{ mostrarMes(month) }}</option>
                            </select>
                            <select v-model="filtrosPagos.status" aria-label="Filtrar por estado">
                                <option value="all">Todos los estados</option>
                                <option value="posted">Confirmados</option>
                                <option value="voided">Anulados</option>
                            </select>
                            <button
                                v-if="filtrosPagos.search || filtrosPagos.bank || filtrosPagos.month || filtrosPagos.status !== 'all'"
                                type="button"
                                class="button secondary small-button"
                                @click="Object.assign(filtrosPagos, { search: '', bank: '', month: '', status: 'all' })"
                            >
                                Limpiar
                            </button>
                        </div>
                        <div class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Referencia
                                        </th>
                                        <th>
                                            Fecha
                                        </th>
                                        <th>
                                            Cuenta
                                        </th>
                                        <th class="numeric">
                                            Recibido Bs
                                        </th>
                                        <th class="numeric">
                                            Equivalente USD
                                        </th>
                                        <th>
                                            Estado
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="payment in pagosPaginados" :key="payment.id">
                                        <td>
                                            <strong>
                                                {{ payment.reference }}
                                            </strong>
                                            <small class="cell-subtext">
                                                Tasa
                                                {{ Number(payment.rate_micros) / 1000000 }}
                                                Bs/USD
                                            </small>
                                        </td>
                                        <td>
                                            {{ mostrarFecha(payment.paid_on) }}
                                        </td>
                                        <td>
                                            {{ nombreBanco(payment.bank_account_id) }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatearImporte(payment.amount_bs_cents, 'VES') }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatearImporte(payment.amount_usd_cents) }}
                                        </td>
                                        <td>
                                            <span
                                                class="badge"
                                                :class="['void', 'voided'].includes(payment.status) ? 'neutral' : 'green'"
                                            >
                                                {{ ['void', 'voided'].includes(payment.status) ? 'Anulado' : 'Confirmado' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <a
                                                    :href="`/documents/payments/${payment.id}`"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="icon-button"
                                                    aria-label="Descargar comprobante"
                                                >
                                                    <Download :size="16" aria-hidden="true" />
                                                </a>
                                                <button
                                                    v-if="can('payments.manage') && can('finance.manage') && !['void', 'voided'].includes(payment.status)"
                                                    type="button"
                                                    class="icon-button"
                                                    aria-label="Anular pago"
                                                    @click="abrirAnulacion('payments', payment)"
                                                >
                                                    <X :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!pagosFiltrados.length">
                                        <td colspan="7" class="empty-cell">
                                            {{ workspace.payments.length ? 'No hay pagos que coincidan con los filtros.' : 'Los pagos registrados aparecerán aquí con su referencia y tasa de cambio.' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="pagosFiltrados.length > PAGE_SIZE" class="table-pagination">
                            <span class="pagination-info">Página {{ paginaPagos }} de {{ paymentsTotalPages }} · {{ pagosFiltrados.length }} registros</span>
                            <div class="button-row">
                                <button type="button" class="button secondary small-button" :disabled="paginaPagos <= 1" @click="paginaPagos--">Anterior</button>
                                <button type="button" class="button secondary small-button" :disabled="paginaPagos >= paymentsTotalPages" @click="paginaPagos++">Siguiente</button>
                            </div>
                        </div>
                    </section>
                </template>
                <template v-if="page === 'treasury'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                TESORERÍA
                            </p>
                            <h1>
                                Gastos y bancos
                            </h1>
                            <p class="muted">
                                Controla los pagos, las cuentas y los fondos de la comunidad.
                            </p>
                        </div>
                        <div v-if="can('treasury.manage')" class="button-row">
                            <button
                                v-if="pestanaTesoreria === 'expenses'"
                                type="button"
                                class="button primary"
                                @click="abrirGasto()"
                            >
                                <Plus :size="18" aria-hidden="true" />
                                Registrar gasto pagado
                            </button>
                            <button v-if="pestanaTesoreria === 'banks'" type="button" class="button primary" @click="abrirCuentaBancaria()">
                                <Plus :size="18" aria-hidden="true" />
                                Agregar cuenta
                            </button>
                            <button v-if="pestanaTesoreria === 'funds'" type="button" class="button primary" @click="abrirFondo()">
                                <Plus :size="18" aria-hidden="true" />
                                Apertura de fondo
                            </button>
                        </div>
                        <button
                            v-if="pestanaTesoreria === 'rates' && can('finance.manage')"
                            type="button"
                            class="button primary"
                            @click="abrirTasa()"
                        >
                            <Plus :size="18" aria-hidden="true" />
                            Registrar tasa
                        </button>
                        <button
                            v-if="pestanaTesoreria === 'templates' && can('finance.manage')"
                            type="button"
                            class="button primary"
                            @click="abrirPlantilla()"
                        >
                            <Plus :size="18" aria-hidden="true" />
                            Agregar concepto
                        </button>
                    </div>
                    <div class="tabs section-tabs" role="tablist" aria-label="Secciones de tesorería">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaTesoreria === 'expenses')"
                            :class="{ active: pestanaTesoreria === 'expenses' }"
                            @click="pestanaTesoreria = 'expenses'"
                            @keydown="handleTabKeydown"
                        >
                            Gastos pagados
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaTesoreria === 'banks')"
                            :class="{ active: pestanaTesoreria === 'banks' }"
                            @click="pestanaTesoreria = 'banks'"
                            @keydown="handleTabKeydown"
                        >
                            Cuentas bancarias
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaTesoreria === 'funds')"
                            :class="{ active: pestanaTesoreria === 'funds' }"
                            @click="pestanaTesoreria = 'funds'"
                            @keydown="handleTabKeydown"
                        >
                            Fondos
                        </button>
                        <button
                            v-if="can('finance.manage')"
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaTesoreria === 'templates')"
                            :class="{ active: pestanaTesoreria === 'templates' }"
                            @click="pestanaTesoreria = 'templates'"
                            @keydown="handleTabKeydown"
                        >
                            Gastos habituales
                        </button>
                        <button
                            v-if="can('finance.view')"
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaTesoreria === 'rates')"
                            :class="{ active: pestanaTesoreria === 'rates' }"
                            @click="pestanaTesoreria = 'rates'"
                            @keydown="handleTabKeydown"
                        >
                            Tasas de cambio
                        </button>
                    </div>
                    <section v-if="pestanaTesoreria === 'expenses'" class="panel">
                        <div class="panel-heading">
                            <h2>Gastos pagados</h2>
                            <span v-if="workspace.expenses.length" class="filter-meta">
                                {{ gastosFiltrados.length }} de {{ workspace.expenses.length }}
                            </span>
                        </div>
                        <div v-if="workspace.expenses.length" class="table-filters">
                            <div class="search-input">
                                <Search :size="16" aria-hidden="true" />
                                <input v-model="filtrosGastos.search" type="search" placeholder="Buscar concepto o referencia…" aria-label="Buscar gasto" />
                            </div>
                            <select v-model="filtrosGastos.bank" aria-label="Filtrar gasto por cuenta">
                                <option value="">Todas las cuentas</option>
                                <option v-for="bank in workspace.banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                            </select>
                            <select v-model="filtrosGastos.fund" aria-label="Filtrar por fondo">
                                <option value="all">Todos los fondos</option>
                                <option v-for="(label, value) in fundLabels" :key="value" :value="value">{{ label }}</option>
                            </select>
                            <select v-model="filtrosGastos.month" aria-label="Filtrar gasto por mes">
                                <option value="">Todos los meses</option>
                                <option v-for="month in mesesGastos" :key="month" :value="month">{{ mostrarMes(month) }}</option>
                            </select>
                            <button
                                v-if="filtrosGastos.search || filtrosGastos.bank || filtrosGastos.fund !== 'all' || filtrosGastos.month"
                                type="button"
                                class="button secondary small-button"
                                @click="Object.assign(filtrosGastos, { search: '', bank: '', fund: 'all', month: '' })"
                            >
                                Limpiar
                            </button>
                        </div>
                        <div class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Concepto
                                        </th>
                                        <th>
                                            Fecha
                                        </th>
                                        <th>
                                            Fondo
                                        </th>
                                        <th class="numeric">
                                            Pagado Bs
                                        </th>
                                        <th class="numeric">
                                            Equivalente USD
                                        </th>
                                        <th>
                                            Estado
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="expense in gastosPaginados" :key="expense.id">
                                        <td>
                                            <strong>
                                                {{ expense.description }}
                                            </strong>
                                            <small class="cell-subtext">
                                                {{ nombreBanco(expense.bank_account_id) }}
                                                ·
                                                {{ expense.reference }}
                                            </small>
                                        </td>
                                        <td>
                                            {{ mostrarFecha(expense.paid_on) }}
                                        </td>
                                        <td>
                                            {{ fundLabels[expense.fund] }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatearImporte(expense.amount_bs_cents, 'VES') }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatearImporte(expense.amount_usd_cents) }}
                                        </td>
                                        <td>
                                            <span
                                                class="badge"
                                                :class="['void', 'voided'].includes(expense.status) ? 'neutral' : 'green'"
                                            >
                                                {{ ['void', 'voided'].includes(expense.status) ? 'Anulado' : 'Confirmado' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('treasury.manage') && !['void', 'voided'].includes(expense.status)"
                                                    type="button"
                                                    class="icon-button"
                                                    aria-label="Anular gasto"
                                                    @click="abrirAnulacion('expenses', expense)"
                                                >
                                                    <X :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!gastosFiltrados.length">
                                        <td colspan="7" class="empty-cell">
                                            {{ workspace.expenses.length ? 'No hay gastos que coincidan con los filtros.' : 'Registra los pagos realizados a servicios y proveedores.' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="gastosFiltrados.length > PAGE_SIZE" class="table-pagination">
                            <span class="pagination-info">Página {{ paginaGastos }} de {{ expensesTotalPages }} · {{ gastosFiltrados.length }} registros</span>
                            <div class="button-row">
                                <button type="button" class="button secondary small-button" :disabled="paginaGastos <= 1" @click="paginaGastos--">Anterior</button>
                                <button type="button" class="button secondary small-button" :disabled="paginaGastos >= expensesTotalPages" @click="paginaGastos++">Siguiente</button>
                            </div>
                        </div>
                    </section>
                    <div v-if="pestanaTesoreria === 'banks'" class="bank-grid">
                        <article v-for="bank in workspace.banks" :key="bank.id" class="panel bank-card">
                            <div class="panel-heading">
                                <span class="bank-icon">
                                    <Wallet :size="22" />
                                </span>
                                <span class="badge" :class="bank.active ? 'green' : 'neutral'">
                                    {{ bank.active ? 'Activa' : 'Inactiva' }}
                                </span>
                            </div>
                            <h2>
                                {{ bank.name }}
                            </h2>
                            <p class="muted small">
                                Saldo registrado
                            </p>
                            <strong class="bank-balance">
                                {{ formatearImporte(bank.balance_bs_cents ?? workspace.dashboard.accounts?.find(account => account.id === bank.id)?.balance_bs_cents ?? bank.opening_balance_bs_cents, 'VES') }}
                            </strong>
                            <p class="bank-opening">
                                Apertura ·
                                {{ formatearImporte(bank.opening_balance_bs_cents, 'VES') }}
                            </p>
                        </article>
                        <section v-if="!workspace.banks.length" class="panel empty-state">
                            <Wallet :size="30" />
                            <h3>
                                Agrega una cuenta bancaria
                            </h3>
                            <p>
                                Permitirá registrar transferencias recibidas y gastos pagados.
                            </p>
                        </section>
                    </div>
                    <div v-if="pestanaTesoreria === 'funds'" class="fund-grid">
                        <article class="panel fund-card">
                            <ShieldCheck :size="24" />
                            <h2>
                                Fondo de reserva
                            </h2>
                            <strong>
                                {{ formatearImporte(workspace.dashboard.reserve_usd_cents) }}
                            </strong>
                            <p>
                                Saldo cobrado y disponible para gastos de reserva.
                            </p>
                        </article>
                        <article class="panel fund-card">
                            <Banknote :size="24" />
                            <h2>
                                Provisiones
                            </h2>
                            <strong>
                                {{ formatearImporte(workspace.dashboard.provision_usd_cents) }}
                            </strong>
                            <p>
                                Saldo registrado para conceptos provisionados.
                            </p>
                        </article>
                    </div>
                    <section v-if="pestanaTesoreria === 'templates'" class="panel">
                        <div class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Concepto
                                        </th>
                                        <th>
                                            Categoría
                                        </th>
                                        <th class="numeric">
                                            Importe habitual
                                        </th>
                                        <th>
                                            Recurrente
                                        </th>
                                        <th>
                                            Estado
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="template in workspace.templates" :key="template.id">
                                        <td>
                                            <strong>
                                                {{ template.description }}
                                            </strong>
                                            <small v-if="template.is_provision" class="cell-subtext">
                                                Provisión
                                            </small>
                                        </td>
                                        <td>
                                            {{ categories[template.category] }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatearImporte(template.amount_usd_cents) }}
                                        </td>
                                        <td>
                                            {{ template.recurring ? 'Sí' : 'No' }}
                                        </td>
                                        <td>
                                            <span class="badge" :class="template.active ? 'green' : 'neutral'">
                                                {{ template.active ? 'Activo' : 'Inactivo' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('finance.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    aria-label="Editar gasto habitual"
                                                    @click="abrirPlantilla(template)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!workspace.templates.length">
                                        <td colspan="6" class="empty-cell">
                                            Guarda los conceptos habituales para reutilizarlos en cada período.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </template>
                <section v-if="page === 'treasury' && pestanaTesoreria === 'rates'" class="panel">
                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>
                                        Fecha de aplicación
                                    </th>
                                    <th class="numeric">
                                        Bs por USD
                                    </th>
                                    <th>
                                        Fuente
                                    </th>
                                    <th>
                                        Fecha de referencia
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="rate in workspace.rates" :key="rate.id">
                                    <td>
                                        {{ mostrarFecha(rate.date) }}
                                    </td>
                                    <td class="numeric">
                                        {{ Number(rate.rate_micros) / 1000000 }}
                                    </td>
                                    <td>
                                        {{ rate.source }}
                                        <small v-if="rate.reason" class="cell-subtext">
                                            {{ rate.reason }}
                                        </small>
                                    </td>
                                    <td>
                                        {{ mostrarFecha(rate.reference_date) }}
                                    </td>
                                </tr>
                                <tr v-if="!workspace.rates.length">
                                    <td colspan="4" class="empty-cell">
                                        Las tasas consultadas y registradas aparecerán aquí.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <template v-if="page === 'documents'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                DOCUMENTOS Y COMUNICACIÓN
                            </p>
                            <h1>
                                Documentos
                            </h1>
                            <p class="muted">
                                Avisos de cobro, estados de cuenta e historial de correos.
                            </p>
                        </div>
                        <button
                            v-if="can('communications.manage')"
                            type="button"
                            class="button primary"
                            @click="abrirComunicacion()"
                        >
                            <Mail :size="18" aria-hidden="true" />
                            Preparar correo
                        </button>
                    </div>
                    <div
                        v-if="can('communications.manage') && ['log', 'array'].includes(workspace.mail_mode)"
                        class="alert info"
                    >
                        <Mail :size="18" aria-hidden="true" />
                        <span class="alert-content">El correo está en modo de vista previa. El superusuario puede conectar la cuenta de Gmail del condominio en Configuración para activar el envío real.</span>
                    </div>
                    <div class="tabs section-tabs" role="tablist" aria-label="Secciones de documentos">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaDocumentos === 'reports')"
                            :class="{ active: pestanaDocumentos === 'reports' }"
                            @click="pestanaDocumentos = 'reports'"
                            @keydown="handleTabKeydown"
                        >
                            Rendición de cuentas
                        </button>
                        <button
                            v-if="can('finance.view')"
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaDocumentos === 'charges')"
                            :class="{ active: pestanaDocumentos === 'charges' }"
                            @click="pestanaDocumentos = 'charges'"
                            @keydown="handleTabKeydown"
                        >
                            Avisos de cobro
                        </button>
                        <button
                            v-if="can('finance.view')"
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaDocumentos === 'statements')"
                            :class="{ active: pestanaDocumentos === 'statements' }"
                            @click="pestanaDocumentos = 'statements'"
                            @keydown="handleTabKeydown"
                        >
                            {{ ['superuser', 'admin'].includes(user.role) ? 'Estados de cuenta y solvencias' : 'Estados de cuenta' }}
                        </button>
                        <button
                            v-if="can('communications.manage')"
                            type="button"
                            role="tab"
                            :aria-selected="String(pestanaDocumentos === 'deliveries')"
                            :class="{ active: pestanaDocumentos === 'deliveries' }"
                            @click="pestanaDocumentos = 'deliveries'"
                            @keydown="handleTabKeydown"
                        >
                            Correos
                        </button>
                    </div>
                    <section class="panel">
                        <div v-if="pestanaDocumentos === 'reports'" class="community-reports">
                            <details v-for="period in workspace.periods.filter(period => period.status === 'issued')" :key="period.id" class="period-report">
                                <summary>
                                    <span>{{ mostrarMes(period.month) }}</span>
                                    <strong>{{ formatearImporte(period.total_usd_cents) }}</strong>
                                </summary>
                                <div class="report-totals">
                                    <span>Base distribuible <strong>{{ formatearImporte(period.net_usd_cents) }}</strong></span>
                                    <span>Reserva del período <strong>{{ formatearImporte(period.reserve_usd_cents) }}</strong></span>
                                    <span>Cuota por TH <strong>{{ formatearImporte(period.unit_charge_usd_cents) }}</strong></span>
                                </div>
                                <div class="table-scroll">
                                    <table>
                                        <thead>
                                            <tr><th>Concepto</th><th>Categoría</th><th class="numeric">Importe USD</th></tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="item in workspace.items.filter(item => item.financial_period_id === period.id)" :key="item.id">
                                                <td>{{ item.description }}</td>
                                                <td>{{ categories[item.category] }}</td>
                                                <td class="numeric">{{ formatearImporte(item.amount_usd_cents) }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                            <p v-if="!workspace.periods.some(period => period.status === 'issued')" class="empty-cell">El detalle de los gastos estará disponible al emitir cada período.</p>
                        </div>
                        <template v-if="pestanaDocumentos === 'charges'">
                            <div class="panel-heading">
                                <h2>Avisos de cobro emitidos</h2>
                                <span v-if="workspace.charges.length" class="filter-meta">
                                    {{ cargosFiltrados.length }} de {{ workspace.charges.length }}
                                </span>
                            </div>
                            <div v-if="workspace.charges.length" class="table-filters">
                                <div class="search-input">
                                    <Search :size="16" aria-hidden="true" />
                                    <input v-model="filtrosCargos.search" type="search" placeholder="Buscar TH o concepto…" aria-label="Buscar aviso de cobro" />
                                </div>
                                <select v-model="filtrosCargos.periodId" aria-label="Filtrar por período">
                                    <option value="">Todos los períodos</option>
                                    <option v-for="period in workspace.periods.filter(p => p.status === 'issued')" :key="period.id" :value="period.id">{{ mostrarMes(period.month) }}</option>
                                </select>
                                <button
                                    v-if="filtrosCargos.search || filtrosCargos.periodId"
                                    type="button"
                                    class="button secondary small-button"
                                    @click="Object.assign(filtrosCargos, { search: '', periodId: '' })"
                                >
                                    Limpiar
                                </button>
                            </div>
                            <div class="table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>
                                                Inmueble
                                            </th>
                                            <th>
                                                Período
                                            </th>
                                            <th>
                                                Concepto
                                            </th>
                                            <th class="numeric">
                                                Importe
                                            </th>
                                            <th>
                                                <span class="sr-only">
                                                    Descargar
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="charge in cargosPaginados" :key="charge.id">
                                            <td>
                                                <strong>
                                                    {{ codigoInmueble(charge.property_id) }}
                                                </strong>
                                            </td>
                                            <td>
                                                {{ mostrarMes(charge.period?.month ?? workspace.periods.find(period => period.id === charge.financial_period_id)?.month) }}
                                            </td>
                                            <td>
                                                {{ charge.description ?? 'Cuota del condominio' }}
                                            </td>
                                            <td class="numeric">
                                                {{ formatearImporte(totalCargo(charge)) }}
                                            </td>
                                            <td>
                                                <a
                                                    :href="`/documents/charges/${charge.id}`"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="text-button"
                                                >
                                                    <Download :size="16" aria-hidden="true" />
                                                    Descargar PDF
                                                </a>
                                            </td>
                                        </tr>
                                        <tr v-if="!cargosFiltrados.length">
                                            <td colspan="5" class="empty-cell">
                                                {{ workspace.charges.length ? 'No hay avisos que coincidan con los filtros.' : 'Los avisos estarán disponibles al emitir un período.' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-if="cargosFiltrados.length > CHARGES_PAGE_SIZE" class="table-pagination">
                                <span class="pagination-info">Página {{ paginaCargos }} de {{ chargesTotalPages }} · {{ cargosFiltrados.length }} avisos</span>
                                <div class="button-row">
                                    <button type="button" class="button secondary small-button" :disabled="paginaCargos <= 1" @click="paginaCargos--">Anterior</button>
                                    <button type="button" class="button secondary small-button" :disabled="paginaCargos >= chargesTotalPages" @click="paginaCargos++">Siguiente</button>
                                </div>
                            </div>
                        </template>
                        <div v-if="pestanaDocumentos === 'statements'" class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Inmueble
                                        </th>
                                        <th>
                                            Propietario
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Descargar
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="property in workspace.properties" :key="property.id">
                                        <td>
                                            <strong>
                                                {{ property.code }}
                                            </strong>
                                        </td>
                                        <td>
                                            {{ ocupantesDe(property.id, 'owner') }}
                                        </td>
                                        <td>
                                            <a
                                                :href="`/documents/properties/${property.id}`"
                                                target="_blank"
                                                rel="noopener"
                                                class="text-button"
                                            >
                                                <Download :size="16" />
                                                Estado de cuenta PDF
                                            </a>
                                            <template v-if="['superuser', 'admin'].includes(user.role)">
                                                <a v-if="property.debt_usd_cents === 0"
                                                    :href="`/documents/properties/${property.id}/solvency`"
                                                    target="_blank" rel="noopener" class="text-button">
                                                    <Download :size="16" /> Solvencia de pago PDF
                                                </a>
                                                <small v-else class="cell-subtext">Solvencia no disponible por deuda pendiente.</small>
                                            </template>
                                        </td>
                                    </tr>
                                    <tr v-if="!workspace.properties.length">
                                        <td colspan="3" class="empty-cell">
                                            No hay inmuebles disponibles para consultar.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <template v-if="pestanaDocumentos === 'deliveries'">
                            <div class="panel-heading">
                                <h2>Historial de correos</h2>
                                <span v-if="workspace.deliveries.length" class="filter-meta">
                                    {{ enviosFiltrados.length }} de {{ workspace.deliveries.length }}
                                </span>
                            </div>
                            <div v-if="workspace.deliveries.length" class="table-filters">
                                <div class="search-input">
                                    <Search :size="16" aria-hidden="true" />
                                    <input v-model="filtrosEnvios.search" type="search" placeholder="Buscar asunto o destinatario…" aria-label="Buscar correo" />
                                </div>
                                <select v-model="filtrosEnvios.status" aria-label="Filtrar correo por estado">
                                    <option value="all">Todos los estados</option>
                                    <option value="sent">Enviados</option>
                                    <option value="preview">Vista previa</option>
                                    <option value="pending">Pendientes</option>
                                    <option value="queued">En cola</option>
                                    <option value="failed">Fallidos</option>
                                </select>
                                <button
                                    v-if="filtrosEnvios.search || filtrosEnvios.status !== 'all'"
                                    type="button"
                                    class="button secondary small-button"
                                    @click="Object.assign(filtrosEnvios, { search: '', status: 'all' })"
                                >
                                    Limpiar
                                </button>
                            </div>
                            <div class="table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>
                                                Asunto
                                            </th>
                                            <th>
                                                Destinatario
                                            </th>
                                            <th>
                                                Estado
                                            </th>
                                            <th>
                                                Fecha
                                            </th>
                                            <th>
                                                <span class="sr-only">
                                                    Acciones
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="delivery in enviosPaginados" :key="delivery.id">
                                            <td>
                                                <strong>
                                                    {{ delivery.subject }}
                                                </strong>
                                            </td>
                                            <td>
                                                {{ delivery.recipient ?? delivery.email ?? delivery.to_email }}
                                            </td>
                                            <td>
                                                <span
                                                    class="badge"
                                                    :class="delivery.status === 'sent' ? 'green' : delivery.status === 'failed' ? 'danger' : 'yellow'"
                                                >
                                                    {{ ({ sent: 'Enviado', pending: 'Pendiente', queued: 'En cola', sending: 'Enviando', preview: 'Vista previa', failed: 'Fallido' })[delivery.status] ?? 'Estado pendiente de actualización' }}
                                                </span>
                                            </td>
                                            <td>
                                                {{ mostrarFecha(delivery.created_at) }}
                                            </td>
                                            <td>
                                                <div class="row-actions">
                                                    <button
                                                        v-if="['preview', 'failed'].includes(delivery.status) && !['log', 'array'].includes(workspace.mail_mode)"
                                                        type="button"
                                                        class="text-button"
                                                        :disabled="busy || confirming"
                                                        @click="pedirConfirmacion({
                                                            title: 'Reenviar correo',
                                                            description: 'Se intentará enviar nuevamente este mensaje al destinatario.',
                                                            details: [
                                                                { label: 'Asunto', value: delivery.subject },
                                                                { label: 'Destinatario', value: delivery.recipient ?? delivery.email ?? delivery.to_email },
                                                            ],
                                                            path: `/api/deliveries/${delivery.id}/retry`,
                                                            method: 'POST',
                                                            confirmLabel: 'Enviar ahora',
                                                            tone: 'primary',
                                                        })"
                                                    >
                                                        Reintentar
                                                    </button>
                                                    <a
                                                        :href="`/api/deliveries/${delivery.id}/preview`"
                                                        target="_blank"
                                                        rel="noopener"
                                                        class="text-button"
                                                    >
                                                        Ver correo
                                                        <ArrowRight :size="15" aria-hidden="true" />
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <tr v-if="!enviosFiltrados.length">
                                            <td colspan="5" class="empty-cell">
                                                {{ workspace.deliveries.length ? 'No hay correos que coincidan con los filtros.' : 'Los correos preparados aparecerán aquí con su estado.' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-if="enviosFiltrados.length > PAGE_SIZE" class="table-pagination">
                                <span class="pagination-info">Página {{ paginaEnvios }} de {{ deliveriesTotalPages }} · {{ enviosFiltrados.length }} mensajes</span>
                                <div class="button-row">
                                    <button type="button" class="button secondary small-button" :disabled="paginaEnvios <= 1" @click="paginaEnvios--">Anterior</button>
                                    <button type="button" class="button secondary small-button" :disabled="paginaEnvios >= deliveriesTotalPages" @click="paginaEnvios++">Siguiente</button>
                                </div>
                            </div>
                        </template>
                    </section>
                </template>
                <template v-if="page === 'users'">
                    <div class="page-heading">
                        <div>
                            <p class="eyebrow">
                                ACCESOS Y PERMISOS
                            </p>
                            <h1>
                                Usuarios
                            </h1>
                            <p class="muted">
                                Asigna a cada persona las herramientas y los inmuebles que necesita.
                            </p>
                        </div>
                        <button type="button" class="button primary" @click="abrirUsuario()">
                            <Plus :size="18" aria-hidden="true" />
                            Invitar persona
                        </button>
                    </div>
                    <section class="panel">
                        <div v-if="loadingUsers && !accounts.length" class="skeleton-card" role="status" aria-live="polite">
                            <span class="sr-only">Cargando usuarios…</span>
                            <div class="skeleton-line title" />
                            <div class="skeleton-line full" />
                            <div class="skeleton-line medium" />
                        </div>
                        <div v-else class="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>
                                            Usuario
                                        </th>
                                        <th>
                                            Rol
                                        </th>
                                        <th>
                                            Estado
                                        </th>
                                        <th>
                                            Acceso
                                        </th>
                                        <th>
                                            <span class="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="account in accounts" :key="account.id">
                                        <td>
                                            <strong>
                                                {{ account.name }}
                                            </strong>
                                            <small class="cell-subtext">
                                                {{ account.email }}
                                            </small>
                                        </td>
                                        <td>
                                            {{ roleLabels[account.role] }}
                                        </td>
                                        <td>
                                            <span
                                                class="badge"
                                                :class="!account.active ? 'neutral' : account.activation_pending ? 'yellow' : 'green'"
                                            >
                                                {{ !account.active ? 'Deshabilitado' : account.activation_pending ? 'Por activar' : 'Habilitado' }}
                                            </span>
                                        </td>
                                        <td>
                                            {{ account.role === 'resident' ? 'Portal del residente' : account.role === 'assistant' ? `${account.permissions?.length ?? 0} permisos` : 'Administración' }}
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    type="button"
                                                    class="icon-button"
                                                    :aria-label="`Editar ${account.name}`"
                                                    @click="abrirUsuario(account)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                                <button
                                                    v-if="account.activation_pending && account.active"
                                                    type="button"
                                                    class="button secondary small-button"
                                                    @click="abrirDialogo('reinvite', 'Renovar invitación', `/api/users/${account.id}/invite`, { name: account.name }, { submitLabel: 'Enviar invitación' })"
                                                >
                                                    {{ account.role === 'resident' ? 'Renovar enlace' : 'Reenviar invitación' }}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!accounts.length">
                                        <td colspan="5" class="empty-cell">
                                            No hay usuarios disponibles.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </template>
            </main>
            <footer class="workspace-footer">
                <span>
                    {{ condominiumName }}
                </span>
                <span>
                    Importes de cuenta en USD · Movimientos bancarios en Bs
                </span>
            </footer>
        </div>
    </div>
    <DialogoFormulario
        v-if="dialog"
        :key="dialog.kind"
        :title="dialog.title"
        :wide="dialog.wide"
        :readonly="dialog.readonly"
        :busy="busy"
        :error="dialogError"
        :errors="fieldErrors"
        :submit-label="dialog.submitLabel ?? 'Guardar'"
        @close="dialog = null"
        @submit="guardarDialogo"
    >
        <div v-if="dialog.kind === 'property'" class="form-grid">
            <label>
                Código del inmueble
                <input v-model="form.code" required placeholder="TH 14-01" maxlength="50" :aria-invalid="fieldError('code') ? 'true' : undefined" />
                <span v-if="fieldError('code')" class="field-error">{{ fieldError('code') }}</span>
            </label>
            <label>
                Ocupación
                <select v-model="form.occupancy_status">
                    <option v-for="(label, value) in occupancyLabels" :key="value" :value="value">
                        {{ label }}
                    </option>
                </select>
            </label>
            <label class="checkbox-label full-width">
                <input v-model="form.active" type="checkbox" />
                Inmueble activo
            </label>
        </div>
        <div v-if="dialog.kind === 'person'" class="form-grid">
            <label class="full-width">
                Nombre y apellido
                <input v-model="form.name" required maxlength="255" autocomplete="name" :aria-invalid="fieldError('name') ? 'true' : undefined" />
                <span v-if="fieldError('name')" class="field-error">{{ fieldError('name') }}</span>
            </label>
            <label>
                Cédula o RIF
                <input v-model="form.identity_number" required placeholder="V-12345678" :aria-invalid="fieldError('identity_number') ? 'true' : undefined" />
                <span v-if="fieldError('identity_number')" class="field-error">{{ fieldError('identity_number') }}</span>
            </label>
            <label>
                Teléfono
                <input v-model="form.phone" type="tel" autocomplete="tel" />
            </label>
            <label class="full-width">
                Correo electrónico
                <input v-model="form.email" type="email" autocomplete="email" :aria-invalid="fieldError('email') ? 'true' : undefined" />
                <span v-if="fieldError('email')" class="field-error">{{ fieldError('email') }}</span>
            </label>
        </div>
        <div v-if="dialog.kind === 'occupancy'" class="form-grid">
            <label class="full-width">
                Inmueble
                <SelectorInmueble
                    v-model="form.property_id"
                    :properties="workspace.properties"
                    placeholder="Seleccionar inmueble"
                    required
                />
            </label>
            <label class="full-width">
                Persona
                <select v-model="form.person_id" required>
                    <option disabled value="">
                        Seleccionar persona
                    </option>
                    <option v-for="person in workspace.people" :key="person.id" :value="person.id">
                        {{ person.name }}
                    </option>
                </select>
            </label>
            <label class="full-width">
                Relación
                <select v-model="form.relationship">
                    <option v-for="(label, value) in relationshipLabels" :key="value" :value="value">
                        {{ label }}
                    </option>
                </select>
            </label>
            <label v-if="form.relationship === 'tenant'" class="checkbox-label full-width">
                <input v-model="form.payment_responsible" type="checkbox" />
                Asignar al inquilino los pagos y avisos de cobro del TH
            </label>
            <label>
                Desde
                <input v-model="form.starts_on" type="date" required />
            </label>
            <label>
                Hasta
                <span class="optional">
                    opcional
                </span>
                <input v-model="form.ends_on" type="date" :min="form.starts_on" />
            </label>
        </div>
        <div v-if="dialog.kind === 'opening'" class="form-grid">
            <p class="form-help full-width">
                Un importe positivo registra deuda. Un importe negativo registra saldo a favor. La apertura se conserva en el historial.
            </p>
            <label>
                Importe en USD
                <input v-model="form.amount_usd" type="number" step="0.01" required />
            </label>
            <label>
                Fecha de corte
                <input v-model="form.date" type="date" required />
            </label>
        </div>
        <div v-if="dialog.kind === 'period'" class="form-grid">
            <label>
                Mes a cobrar
                <input v-model="form.month" type="month" required :aria-invalid="fieldError('month') ? 'true' : undefined" />
                <span v-if="fieldError('month')" class="field-error">{{ fieldError('month') }}</span>
            </label>
            <label>
                Fondo de reserva · %
                <input v-model="form.reserve_percentage" type="number" min="0" max="100" step="0.01" required />
                <span class="form-help">
                    Porcentaje sobre la base distribuible.
                </span>
            </label>
        </div>
        <div v-if="['item', 'template'].includes(dialog.kind)" class="form-grid">
            <label class="full-width">
                Concepto
                <input
                    v-model="form.description"
                    required
                    maxlength="500"
                    placeholder="Mantenimiento de áreas verdes"
                    :aria-invalid="fieldError('description') ? 'true' : undefined"
                />
                <span v-if="fieldError('description')" class="field-error">{{ fieldError('description') }}</span>
            </label>
            <label class="full-width">
                Categoría
                <select v-model="form.category">
                    <option v-for="(label, value) in categories" :key="value" :value="value">
                        {{ label }}
                    </option>
                </select>
            </label>
            <label>
                Importe USD
                <input v-model="form.amount_usd" type="number" step="0.01" required :aria-invalid="fieldError('amount_usd') ? 'true' : undefined" />
                <span v-if="fieldError('amount_usd')" class="field-error">{{ fieldError('amount_usd') }}</span>
                <span class="form-help">
                    Un valor negativo reduce el reparto.
                </span>
            </label>
            <label v-if="dialog.kind === 'item'">
                Fecha del servicio
                <span class="optional">
                    opcional
                </span>
                <input v-model="form.service_date" type="date" />
            </label>
            <label class="checkbox-label">
                <input v-model="form.is_provision" type="checkbox" />
                Corresponde a una provisión
            </label>
            <template v-if="dialog.kind === 'template'">
                <label class="checkbox-label">
                    <input v-model="form.recurring" type="checkbox" />
                    Incluir en gastos habituales
                </label>
                <label class="checkbox-label">
                    <input v-model="form.active" type="checkbox" />
                    Concepto activo
                </label>
            </template>
        </div>
        <div v-if="dialog.kind === 'bank'" class="form-grid">
            <label class="full-width">
                Nombre de la cuenta
                <input v-model="form.name" required placeholder="Banco Caroní · Cuenta corriente" />
            </label>
            <label class="full-width">
                Saldo inicial Bs
                <input v-model="form.opening_balance_bs" type="number" step="0.01" min="0" required />
            </label>
        </div>
        <div v-if="dialog.kind === 'fund'" class="form-grid">
            <label class="full-width">
                Fondo
                <select v-model="form.fund">
                    <option value="reserve">
                        Reserva
                    </option>
                    <option value="provision">
                        Provisión
                    </option>
                </select>
            </label>
            <label>
                Saldo inicial USD
                <input v-model="form.amount_usd" type="number" step="0.01" min="0.01" required />
            </label>
            <label>
                Fecha de corte
                <input v-model="form.date" type="date" required />
            </label>
            <p class="form-help full-width">
                Registra fondos existentes. El saldo bancario se incorpora desde la cuenta bancaria correspondiente.
            </p>
        </div>
        <template v-if="['payment', 'expense'].includes(dialog.kind)">
            <div class="form-grid">
                <label v-if="dialog.kind === 'expense'" class="full-width">
                    Descripción del gasto
                    <input v-model="form.description" required :aria-invalid="fieldError('description') ? 'true' : undefined" />
                    <span v-if="fieldError('description')" class="field-error">{{ fieldError('description') }}</span>
                </label>
                <label>
                    Cuenta bancaria
                    <select v-model="form.bank_account_id" required :aria-invalid="fieldError('bank_account_id') ? 'true' : undefined">
                        <option disabled value="">
                            Seleccionar cuenta
                        </option>
                        <option
                            v-for="bank in workspace.banks.filter(bank => bank.active)"
                            :key="bank.id"
                            :value="bank.id"
                        >
                            {{ bank.name }}
                        </option>
                    </select>
                    <span v-if="fieldError('bank_account_id')" class="field-error">{{ fieldError('bank_account_id') }}</span>
                </label>
                <label>
                    Fecha de la transferencia
                    <input v-model="form.paid_on" type="date" required :max="fechaLocal()" :aria-invalid="fieldError('paid_on') ? 'true' : undefined" />
                    <span v-if="fieldError('paid_on')" class="field-error">{{ fieldError('paid_on') }}</span>
                </label>
                <label>
                    Referencia bancaria
                    <input v-model="form.reference" required autocomplete="off" :aria-invalid="fieldError('reference') ? 'true' : undefined" />
                    <span v-if="fieldError('reference')" class="field-error">{{ fieldError('reference') }}</span>
                </label>
                <label>
                    Importe Bs
                    <input v-model="form.amount_bs" type="number" step="0.01" min="0.01" required :aria-invalid="fieldError('amount_bs') ? 'true' : undefined" />
                    <span v-if="fieldError('amount_bs')" class="field-error">{{ fieldError('amount_bs') }}</span>
                </label>
                <label>
                    Tasa BCV · Bs por USD
                    <input v-model="form.rate" type="number" step="0.000001" min="0.000001" :readonly="!can('finance.manage')" required :aria-invalid="fieldError('rate') ? 'true' : undefined" />
                    <span v-if="fieldError('rate')" class="field-error">{{ fieldError('rate') }}</span>
                </label>
                <div class="rate-action">
                    <button type="button" class="button secondary" :aria-busy="loadingRate || undefined" :disabled="loadingRate" @click="consultarTasa">
                        <RefreshCw :size="16" :class="{ spin: loadingRate }" aria-hidden="true" />
                        {{ loadingRate ? 'Consultando…' : 'Consultar tasa de esta fecha' }}
                    </button>
                </div>
                <label class="full-width">
                    Fuente de la tasa
                    <input
                        v-model="form.rate_source"
                        :readonly="!can('finance.manage')"
                        required
                        placeholder="BCV · referencia de la tasa consultada"
                    />
                </label>
                <template v-if="dialog.kind === 'expense'">
                    <label>
                        Fondo utilizado
                        <select v-model="form.fund">
                            <option v-for="(label, value) in fundLabels" :key="value" :value="value">
                                {{ label }}
                            </option>
                        </select>
                    </label>
                    <label>
                        Concepto del período
                        <span class="optional">
                            opcional
                        </span>
                        <select v-model="form.period_item_id">
                            <option value="">
                                Sin vinculación
                            </option>
                            <option
                                v-for="item in workspace.items.filter(item => item.amount_usd_cents > 0)"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.description }}
                            </option>
                        </select>
                    </label>
                </template>
            </div>
            <div class="conversion-preview">
                <span>
                    Equivalente de la transferencia
                </span>
                <strong>
                    {{ formatearImporte(rateEquivalentCents) }}
                </strong>
            </div>
            <p v-if="form.rate_source && form.rate" class="form-help rate-reference">
                {{ form.rate_source }} · Referencia del {{ mostrarFecha(form.rate_reference_date) }}
            </p>
            <div v-if="dialog.kind === 'payment'" class="payment-splits">
                <div class="panel-heading">
                    <h3>
                        Aplicar a inmuebles
                    </h3>
                    <button
                        type="button"
                        class="text-button"
                        @click="form.splits.push({ property_id: '', amount_usd: '' })"
                    >
                        <Plus :size="16" />
                        Agregar inmueble
                    </button>
                </div>
                <div v-for="(split, index) in form.splits" :key="index" class="split-row">
                    <label>
                        Inmueble
                        <SelectorInmueble
                            v-model="split.property_id"
                            :properties="workspace.properties"
                            placeholder="Seleccionar TH"
                            required
                        />
                    </label>
                    <label>
                        Aplicar USD
                        <input v-model="split.amount_usd" type="number" step="0.01" min="0.01" required />
                    </label>
                    <button
                        v-if="form.splits.length > 1"
                        type="button"
                        class="icon-button"
                        aria-label="Quitar inmueble del reparto"
                        @click="form.splits.splice(index, 1)"
                    >
                        <Trash2 :size="17" />
                    </button>
                </div>
                <p class="form-help" :class="{ 'validation-error': splitCents !== rateEquivalentCents }">
                    Distribuido
                    {{ formatearImporte(splitCents) }}
                    de
                    {{ formatearImporte(rateEquivalentCents) }}
                    . El excedente sobre la deuda quedará a favor del inmueble.
                </p>
            </div>
        </template>
        <div v-if="dialog.kind === 'attachment'" class="form-grid">
            <label class="full-width">
                Comprobante del gasto
                <input
                    type="file"
                    accept="application/pdf,image/jpeg,image/png"
                    required
                    @change="attachmentFile = $event.target.files[0]"
                />
                <span class="form-help">
                    PDF, JPG o PNG. Tamaño máximo de 5 MB.
                </span>
            </label>
        </div>
        <div v-if="dialog.kind === 'rate'" class="form-grid">
            <label>
                Fecha de aplicación
                <input v-model="form.date" type="date" :max="fechaLocal()" required :aria-invalid="fieldError('date') ? 'true' : undefined" />
                <span v-if="fieldError('date')" class="field-error">{{ fieldError('date') }}</span>
            </label>
            <label>
                Tasa · Bs por USD
                <input v-model="form.rate" type="number" min="0.000001" step="0.000001" required :aria-invalid="fieldError('rate') ? 'true' : undefined" />
                <span v-if="fieldError('rate')" class="field-error">{{ fieldError('rate') }}</span>
            </label>
            <label class="full-width">
                Fuente y motivo del registro
                <textarea
                    v-model="form.reason"
                    rows="3"
                    required
                    minlength="5"
                    maxlength="255"
                    placeholder="Referencia de la tasa BCV utilizada para esta fecha"
                    :aria-invalid="fieldError('reason') ? 'true' : undefined"
                >
                </textarea>
                <span v-if="fieldError('reason')" class="field-error">{{ fieldError('reason') }}</span>
            </label>
        </div>
        <div v-if="dialog.kind === 'settings'" class="form-grid">
            <label class="full-width">
                Nombre del condominio
                <input v-model="form.condominium_name" required maxlength="150" :aria-invalid="fieldError('condominium_name') ? 'true' : undefined" />
                <span v-if="fieldError('condominium_name')" class="field-error">{{ fieldError('condominium_name') }}</span>
            </label>
            <label>
                Inmuebles para el reparto de cuotas
                <input v-model.number="form.units_count" type="number" min="1" max="1000000" step="1" required :aria-invalid="fieldError('units_count') ? 'true' : undefined" />
                <span v-if="fieldError('units_count')" class="field-error">{{ fieldError('units_count') }}</span>
            </label>
            <label>
                RIF
                <input v-model="form.rif" maxlength="30" :aria-invalid="fieldError('rif') ? 'true' : undefined" />
                <span v-if="fieldError('rif')" class="field-error">{{ fieldError('rif') }}</span>
            </label>
            <label class="full-width">
                Correo de contacto y respuestas
                <input v-model.trim="form.contact_email" type="email" maxlength="255" placeholder="administracion@condominio.com" :aria-invalid="fieldError('contact_email') ? 'true' : undefined" />
                <span v-if="fieldError('contact_email')" class="field-error">{{ fieldError('contact_email') }}</span>
                <span class="form-help">
                    Aparece en el encabezado de los PDFs y en el pie de los correos, y recibe las respuestas («Reply-To») cuando un vecino responde un mensaje enviado por el sistema.
                </span>
                <button
                    v-if="workspace.gmail?.connected && workspace.gmail.email && form.contact_email !== workspace.gmail.email"
                    type="button"
                    class="text-button"
                    @click="form.contact_email = workspace.gmail.email"
                >
                    Usar el mismo correo de Gmail conectado ({{ workspace.gmail.email }})
                </button>
            </label>
            <fieldset v-if="workspace.gmail" class="full-width">
                <legend>Envío oficial con Gmail (gmail.googleapis.com)</legend>
                <div class="gmail-connection-card">
                    <div class="gmail-connection-header">
                        <div class="gmail-account-meta">
                            <span class="badge" :class="workspace.gmail.connected ? 'green' : 'yellow'">
                                {{ workspace.gmail.connected ? 'Gmail conectado' : workspace.gmail.configured ? 'Sin cuenta conectada' : 'Credenciales pendientes' }}
                            </span>
                            <strong v-if="workspace.gmail.email">{{ workspace.gmail.email }}</strong>
                        </div>
                        <div class="button-row">
                            <button
                                type="button"
                                class="button secondary small-button"
                                :aria-expanded="String(showGmailGuide || !workspace.gmail.configured)"
                                aria-controls="gmail-setup-guide"
                                @click="showGmailGuide = !showGmailGuide"
                            >
                                <BookOpen :size="15" aria-hidden="true" />
                                {{ showGmailGuide ? 'Ocultar guía' : 'Guía paso a paso' }}
                            </button>
                            <a v-if="workspace.gmail.configured" :href="workspace.gmail.connect_url" class="button small-button" :class="workspace.gmail.connected ? 'secondary' : 'primary'">
                                <Mail :size="15" aria-hidden="true" />
                                {{ workspace.gmail.connected ? 'Cambiar cuenta de Gmail' : 'Conectar cuenta de Gmail' }}
                            </a>
                            <button
                                v-if="workspace.gmail.connected"
                                type="button"
                                class="button secondary small-button"
                                :disabled="gmailBusy"
                                @click="desconectarGmail"
                            >
                                Desconectar
                            </button>
                        </div>
                    </div>
                    <p v-if="workspace.gmail.connected" class="form-help">
                        Todos los comunicados, avisos de cobro, recibos de pago e invitaciones se envían desde esta cuenta mediante autorización segura de Google (OAuth 2.0), sin guardar tu contraseña de Gmail.
                    </p>
                    <p v-else-if="workspace.gmail.configured" class="form-help">
                        Pulsa «Conectar cuenta de Gmail» para elegir en Google la cuenta oficial desde la que saldrán los correos del condominio.
                    </p>
                    <p v-else class="form-help">
                        Aún falta preparar la conexión con Google. Sigue la guía: toma unos 10 minutos y solo se hace una vez.
                    </p>
                    <div v-if="showGmailGuide || !workspace.gmail.configured" id="gmail-setup-guide" class="setup-guide">
                        <div class="setup-guide-intro">
                            <strong>¿Qué es esto?</strong>
                            <p>
                                Google exige que cada aplicación que envía correos se registre una vez en Google Cloud. Así el condominio obtiene permiso para enviar mensajes desde su Gmail sin guardar la contraseña de la cuenta (autorización OAuth 2.0).
                            </p>
                        </div>
                        <ol class="setup-steps">
                            <li v-for="(step, index) in gmailGuideSteps" :key="step.title" class="setup-step" :class="{ 'is-done': step.done }">
                                <span class="setup-step-number" aria-hidden="true">
                                    <Check v-if="step.done" :size="14" />
                                    <template v-else>{{ index + 1 }}</template>
                                </span>
                                <div class="setup-step-body">
                                    <strong>
                                        {{ step.title }}
                                        <span v-if="step.done" class="sr-only">(completado)</span>
                                    </strong>
                                    <p>{{ step.text }}</p>
                                    <a v-if="step.link" :href="step.link" target="_blank" rel="noopener noreferrer" class="text-button">
                                        {{ step.linkLabel }}
                                        <ExternalLink :size="14" aria-hidden="true" />
                                        <span class="sr-only">(se abre en una pestaña nueva)</span>
                                    </a>
                                    <template v-if="step.redirect">
                                        <div class="copy-field">
                                            <input ref="redirectUriInputRef" :value="workspace.gmail.redirect_uri" readonly aria-label="URI de redireccionamiento para Google Cloud" @focus="$event.target.select()" />
                                            <button type="button" class="button secondary small-button" @click="copiarUriRedireccion">
                                                <Check v-if="copiedRedirectUri" :size="15" aria-hidden="true" />
                                                <Copy v-else :size="15" aria-hidden="true" />
                                                {{ copiedRedirectUri ? 'Copiada' : 'Copiar' }}
                                            </button>
                                        </div>
                                        <p v-if="gmailRedirectNeedsHttps" class="field-error">
                                            Google solo acepta direcciones con https:// fuera de esta computadora. Activa el certificado SSL de tu dominio antes de conectar.
                                        </p>
                                    </template>
                                    <div v-if="step.credentials" class="setup-credentials">
                                        <p v-if="workspace.gmail.configured" class="form-help">
                                            Credenciales activas ({{ workspace.gmail.credentials_source === 'env' ? 'archivo .env del servidor' : 'guardadas en la aplicación' }}): {{ workspace.gmail.client_id_preview }}. Escribe otras solo si quieres reemplazarlas.
                                        </p>
                                        <label>
                                            ID de cliente (Client ID)
                                            <input
                                                v-model.trim="gmailCredentials.client_id"
                                                autocomplete="off"
                                                spellcheck="false"
                                                placeholder="123456789-abc.apps.googleusercontent.com"
                                                :aria-invalid="gmailCredentialErrors.client_id ? 'true' : undefined"
                                                @keydown.enter.prevent="guardarCredencialesGmail"
                                            />
                                        </label>
                                        <label>
                                            Secreto del cliente (Client Secret)
                                            <input
                                                v-model.trim="gmailCredentials.client_secret"
                                                type="password"
                                                autocomplete="new-password"
                                                spellcheck="false"
                                                :placeholder="workspace.gmail.configured ? 'Déjalo vacío para conservar el actual' : 'GOCSPX-…'"
                                                :aria-invalid="gmailCredentialErrors.client_secret ? 'true' : undefined"
                                                @keydown.enter.prevent="guardarCredencialesGmail"
                                            />
                                        </label>
                                        <div class="button-row">
                                            <button
                                                type="button"
                                                class="button primary small-button"
                                                :disabled="gmailBusy || !gmailCredentials.client_id"
                                                :aria-busy="gmailBusy || undefined"
                                                @click="guardarCredencialesGmail"
                                            >
                                                <LoaderCircle v-if="gmailBusy" class="spin" :size="15" aria-hidden="true" />
                                                {{ gmailBusy ? 'Guardando…' : 'Guardar credenciales' }}
                                            </button>
                                        </div>
                                    </div>
                                    <a v-if="index === gmailGuideSteps.length - 1 && workspace.gmail.configured && !workspace.gmail.connected" :href="workspace.gmail.connect_url" class="button primary small-button">
                                        <Mail :size="15" aria-hidden="true" />
                                        Conectar cuenta de Gmail
                                    </a>
                                </div>
                            </li>
                        </ol>
                        <div class="setup-guide-note">
                            <strong>Publicar desde esta PC con Tailscale Funnel (gratis y con https:// fijo)</strong>
                            <p>
                                1) Inicia sesión en Tailscale en esta PC y habilita «HTTPS Certificates» y «Funnel» en tu panel de Tailscale.
                                2) En la terminal ejecuta <code>npm run produccion:instalar-inicio</code> y <code>tailscale funnel --bg 8000</code>.
                                3) Abre la dirección <code>https://…ts.net</code> que te entrega Tailscale, entra a esta guía, copia la nueva dirección del paso 4 en Google Cloud y pulsa «Conectar cuenta de Gmail».
                            </p>
                        </div>
                    </div>
                    <template v-if="!['log', 'array'].includes(workspace.mail_mode)">
                        <label>
                            Probar envío de correo
                            <div class="copy-field">
                                <input
                                    v-model.trim="testEmailRecipient"
                                    type="email"
                                    placeholder="destino@correo.com"
                                    aria-label="Correo destinatario para prueba"
                                />
                                <button
                                    type="button"
                                    class="button secondary"
                                    :disabled="gmailBusy"
                                    :aria-busy="gmailBusy || undefined"
                                    @click="enviarCorreoPrueba"
                                >
                                    <LoaderCircle v-if="gmailBusy" class="spin" :size="16" aria-hidden="true" />
                                    <Send v-else :size="16" aria-hidden="true" />
                                    {{ gmailBusy ? 'Enviando…' : 'Enviar correo de prueba' }}
                                </button>
                            </div>
                        </label>
                    </template>
                    <div v-if="gmailMessage" class="alert success" role="status">
                        <Check :size="17" aria-hidden="true" />
                        <span class="alert-content">{{ gmailMessage }}</span>
                    </div>
                    <div v-if="gmailError" class="alert error" role="alert">
                        <AlertCircle :size="17" aria-hidden="true" />
                        <span class="alert-content">{{ gmailError }}</span>
                    </div>
                </div>
            </fieldset>
            <label class="full-width">
                Instrucciones bancarias
                <textarea v-model="form.bank_instructions" rows="3" maxlength="1500">
                </textarea>
            </label>
            <label class="full-width">
                Notas para los avisos de cobro
                <textarea v-model="form.notes" rows="6" maxlength="4000">
                </textarea>
            </label>
            <label v-if="workspace.settings.demo" class="checkbox-label full-width">
                <input v-model="form.demo" type="checkbox" />
                Mantener etiqueta «Demostración» en la barra superior y en los documentos PDF
            </label>
            <button type="button" class="text-button" @click="abrirAuditoria">
                <ShieldCheck :size="16" />
                Consultar registro de actividad
            </button>
        </div>
        <div v-if="dialog.kind === 'audit'" class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>
                            Fecha
                        </th>
                        <th>
                            Acción
                        </th>
                        <th>
                            Registro
                        </th>
                        <th>
                            Usuario
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="entry in workspace.audit" :key="entry.id">
                        <td>
                            {{ mostrarFecha(entry.created_at) }}
                        </td>
                        <td>
                            {{ activityLabels[entry.action] ?? entry.action }}
                        </td>
                        <td>
                            {{ entityLabels[entry.entity] ?? entry.entity }}
                            #
                            {{ entry.entity_id }}
                        </td>
                        <td>
                            {{ entry.user_id ?? entry.actor_id ?? '—' }}
                        </td>
                    </tr>
                    <tr v-if="!workspace.audit.length">
                        <td colspan="4" class="empty-cell">
                            Todavía no hay actividad registrada.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="dialog.kind === 'void'" class="form-grid">
            <p class="form-help full-width">
                La operación se revertirá conservando su registro y el motivo de anulación.
            </p>
            <label class="full-width">
                Motivo
                <textarea v-model="form.reason" required minlength="5" rows="3" :aria-invalid="fieldError('reason') ? 'true' : undefined">
                </textarea>
                <span v-if="fieldError('reason')" class="field-error">{{ fieldError('reason') }}</span>
            </label>
        </div>
        <div v-if="dialog.kind === 'communication'" class="form-grid">
            <label>
                Tipo de correo
                <select v-model="form.kind">
                    <option value="announcement">
                        Comunicado general
                    </option>
                    <option value="notice">
                        Aviso de cobro
                    </option>
                </select>
            </label>
            <label v-if="form.kind === 'notice'">
                Período
                <select v-model="form.period_id" required :aria-invalid="fieldError('period_id') ? 'true' : undefined">
                    <option disabled value="">
                        Seleccionar período
                    </option>
                    <option
                        v-for="period in workspace.periods.filter(period => period.status === 'issued')"
                        :key="period.id"
                        :value="period.id"
                    >
                        {{ mostrarMes(period.month) }}
                    </option>
                </select>
                <span v-if="fieldError('period_id')" class="field-error">{{ fieldError('period_id') }}</span>
            </label>
            <label class="full-width">
                Asunto
                <input v-model="form.subject" required maxlength="200" :aria-invalid="fieldError('subject') ? 'true' : undefined" />
                <span v-if="fieldError('subject')" class="field-error">{{ fieldError('subject') }}</span>
            </label>
            <label class="full-width">
                Mensaje
                <textarea v-model="form.body" required maxlength="10000" rows="5" :aria-invalid="fieldError('body') ? 'true' : undefined">
                </textarea>
                <span v-if="fieldError('body')" class="field-error">{{ fieldError('body') }}</span>
            </label>
            <fieldset class="full-width">
                <legend>
                    Destinatarios
                </legend>
                <p class="form-help">
                    Sin selección se incluyen todos los inmuebles autorizados con correo registrado.
                </p>
                <div class="checkbox-grid property-checkboxes">
                    <label v-for="property in workspace.properties" :key="property.id" class="checkbox-label">
                        <input v-model="form.property_ids" type="checkbox" :value="property.id" />
                        {{ property.code }}
                    </label>
                </div>
            </fieldset>
        </div>
        <p v-if="dialog.kind === 'reinvite'">Se emitirá una invitación para {{ form.name }}.</p>
        <div v-if="dialog.kind === 'invitation'" class="form-grid">
            <label class="full-width">Enlace de un solo uso · 72 horas
                <div class="copy-field">
                    <input ref="invitationInputRef" :value="form.url" readonly @focus="$event.target.select()" />
                    <button type="button" class="button secondary" @click="copiarEnlaceInvitacion">
                        <Check v-if="copiedInvitation" :size="16" aria-hidden="true" />
                        <Copy v-else :size="16" aria-hidden="true" />
                        {{ copiedInvitation ? 'Copiado' : 'Copiar enlace' }}
                    </button>
                </div>
            </label>
            <p class="full-width form-help">Copia el enlace y envíalo por correo privado después de verificar que la persona corresponde al TH.</p>
        </div>
        <div v-if="dialog.kind === 'user'" class="form-grid">
            <label>
                Nombre
                <input v-model="form.name" required autocomplete="off" :aria-invalid="fieldError('name') ? 'true' : undefined" />
                <span v-if="fieldError('name')" class="field-error">{{ fieldError('name') }}</span>
            </label>
            <label v-if="form.role !== 'resident'">
                Correo electrónico
                <input v-model="form.email" type="email" required :readonly="dialog.method === 'PUT' && !dialog.pending" autocomplete="off" :aria-invalid="fieldError('email') ? 'true' : undefined" />
                <span v-if="fieldError('email')" class="field-error">{{ fieldError('email') }}</span>
            </label>
            <label>
                Rol
                <select v-model="form.role" :disabled="dialog.pending">
                    <option value="assistant">
                        Asistente
                    </option>
                    <option value="resident">Residente</option>
                    <option v-if="user.role === 'superuser' || form.role === 'admin'" value="admin">
                        Administrador
                    </option>
                    <option v-if="user.role === 'superuser'" value="superuser">Superusuario</option>
                </select>
            </label>
            <label class="checkbox-label full-width">
                <input v-model="form.active" type="checkbox" />
                Cuenta habilitada
            </label>
            <p v-if="dialog.method === 'POST'" class="form-help full-width">{{ form.role === 'resident' ? 'El residente indicará su correo al abrir la invitación de su TH.' : 'La persona recibirá por correo un enlace para elegir su contraseña.' }}</p>
            <fieldset v-if="form.role === 'assistant'" class="full-width">
                <legend>
                    Permisos
                </legend>
                <div class="checkbox-grid">
                    <label v-for="permission in availablePermissions" :key="permission" class="checkbox-label">
                        <input v-model="form.permissions" type="checkbox" :value="permission" />
                        {{ permissionLabels[permission] ?? permission }}
                    </label>
                </div>
            </fieldset>
            <fieldset v-if="['assistant', 'resident'].includes(form.role)" class="full-width">
                <legend>
                    Inmuebles asignados
                </legend>
                <div class="checkbox-grid property-checkboxes">
                    <label v-for="property in workspace.properties" :key="property.id" class="checkbox-label">
                        <input v-model="form.property_ids" type="checkbox" :value="property.id" />
                        {{ property.code }}
                    </label>
                </div>
            </fieldset>
        </div>
        <div v-if="dialog.kind === 'statement' && statement">
            <div class="statement-summary">
                <div>
                    <span>
                        Deuda pendiente
                    </span>
                    <strong class="tabular" :class="statement.debt_usd_cents > 0 ? 'amount-due' : 'amount-settled'">
                        {{ formatearImporte(statement.debt_usd_cents) }}
                    </strong>
                </div>
                <div>
                    <span>
                        Saldo a favor
                    </span>
                    <strong class="tabular" :class="statement.credit_usd_cents > 0 ? 'amount-credit' : 'amount-settled'">
                        {{ formatearImporte(statement.credit_usd_cents) }}
                    </strong>
                </div>
                <span class="badge" :class="statement.debt_usd_cents > 0 ? 'yellow' : 'green'">
                    {{ statement.debt_usd_cents > 0 ? 'Saldo pendiente' : 'Solvente' }}
                </span>
                <a
                    :href="`/documents/properties/${form.property_id}`"
                    target="_blank"
                    rel="noopener"
                    class="button secondary"
                >
                    <Download :size="16" aria-hidden="true" />
                    Descargar PDF
                </a>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>
                                Concepto
                            </th>
                            <th>
                                Fecha
                            </th>
                            <th class="numeric">
                                Cargo
                            </th>
                            <th class="numeric">
                                Pendiente
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="charge in statement.charges" :key="charge.id">
                            <td>
                                {{ charge.description ?? 'Cuota del condominio' }}
                            </td>
                            <td>
                                {{ mostrarFecha(charge.charged_on) }}
                            </td>
                            <td class="numeric">
                                {{ formatearImporte(totalCargo(charge)) }}
                            </td>
                            <td class="numeric">
                                {{ formatearImporte(charge.outstanding_usd_cents) }}
                            </td>
                        </tr>
                        <tr v-if="!statement.charges?.length">
                            <td colspan="4" class="empty-cell">
                                Este inmueble todavía no tiene cargos.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <h3 class="statement-subheading">Abonos y anticipos</h3>
            <div class="table-scroll">
                <table>
                    <thead><tr><th>Concepto</th><th>Fecha</th><th class="numeric">Abono USD</th><th class="numeric">A favor USD</th></tr></thead>
                    <tbody>
                        <tr v-for="credit in statement.credits" :key="credit.id">
                            <td>{{ credit.kind === 'opening' ? 'Saldo inicial a favor' : `Transferencia ${credit.payment?.reference ?? ''}` }}</td>
                            <td>{{ mostrarFecha(credit.credited_on) }}</td>
                            <td class="numeric">{{ formatearImporte(credit.amount_usd_cents) }}</td>
                            <td class="numeric">{{ formatearImporte(credit.available_usd_cents) }}</td>
                        </tr>
                        <tr v-if="!statement.credits?.length"><td colspan="4" class="empty-cell">Todavía no hay abonos registrados.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </DialogoFormulario>
    <DialogoFormulario
        v-if="confirmAction"
        :title="confirmAction.title"
        :description="confirmAction.description"
        :busy="confirming"
        :submit-label="confirmAction.confirmLabel"
        :submit-tone="confirmAction.tone"
        @close="confirmAction = null"
        @submit="ejecutarConfirmacion"
    >
        <div class="confirm-summary">
            <dl v-if="confirmAction.details?.length" class="confirm-details">
                <div v-for="detail in confirmAction.details" :key="detail.label" class="confirm-row">
                    <dt>{{ detail.label }}</dt>
                    <dd>{{ detail.value }}</dd>
                </div>
            </dl>
        </div>
    </DialogoFormulario>
</template>
