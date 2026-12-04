<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import {
    AlertCircle, ArrowDownLeft, ArrowRight, ArrowUpRight, Banknote, Building2, CalendarDays,
    Check, Clock, Copy, Download, Eye, EyeOff, FileText, Home, Leaf, LoaderCircle,
    LogOut, Mail, Menu, Paperclip, Pencil, Plus, RefreshCw, Search, Send, Settings, ShieldCheck,
    Trash2, Users, Wallet, X,
} from '@lucide/vue';
import DialogoFormulario from './components/DialogoFormulario.vue';
import PortalResidente from './components/PortalResidente.vue';
import AccesoCuenta from './components/AccesoCuenta.vue';
import ReportesDePago from './components/ReportesDePago.vue';
import MarcaCondominio from './components/MarcaCondominio.vue';
import IlustracionTerrazas from './components/IlustracionTerrazas.vue';
import { api, decimalAmount, displayDate, displayMonth, formatMoney, localDate } from './api';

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
    sector_fixed: 'Gastos fijos del Sector C',
    sector_variable: 'Gastos variables del Sector C',
    common_fixed: 'Gastos comunes fijos',
    common_variable: 'Gastos comunes variables',
};
const occupancyLabels = { occupied: 'Ocupado', rented: 'Alquilado', vacant: 'Desocupado' };
const relationshipLabels = { owner: 'Propietario', tenant: 'Inquilino', resident: 'Residente' };
const roleLabels = { admin: 'Administrador', assistant: 'Asistente', resident: 'Residente' };
const accessPage = window.location.pathname === '/acceso';
const fundLabels = { operating: 'Operativo', reserve: 'Reserva', provision: 'Provisión' };
const activityLabels = {
    create: 'Creación', update: 'Actualización', save: 'Registro guardado', delete: 'Retiro de borrador',
    issue: 'Emisión de cuotas', payment: 'Pago recibido', expense: 'Gasto pagado', void: 'Anulación',
    opening: 'Apertura de saldo', attach: 'Comprobante adjunto', load_recurring: 'Carga de gastos habituales',
    rate: 'Registro de tasa', settings: 'Configuración', email_prepare: 'Preparación de correo',
};
const entityLabels = {
    properties: 'Inmueble', people: 'Persona', occupancies: 'Relación con inmueble', financial_periods: 'Período',
    period_items: 'Concepto', expense_templates: 'Gasto habitual', bank_accounts: 'Cuenta bancaria',
    payments: 'Pago', expenses: 'Gasto', users: 'Usuario', exchange_rates: 'Tasa', deliveries: 'Correo',
    settings: 'Configuración', fund_openings: 'Fondo',
};
const permissionLabels = {
    'community.view': 'Consultar comunidad', 'community.manage': 'Gestionar comunidad',
    'finance.view': 'Consultar períodos', 'finance.manage': 'Gestionar períodos y cuotas',
    'payments.view': 'Consultar pagos', 'payments.manage': 'Registrar y verificar pagos',
    'treasury.view': 'Consultar gastos y bancos', 'treasury.manage': 'Gestionar gastos y fondos',
    'reports.view': 'Consultar documentos', 'communications.manage': 'Enviar correos',
    'users.manage': 'Administrar usuarios', 'settings.manage': 'Modificar configuración',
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
const communityTab = ref('properties');
const treasuryTab = ref('expenses');
const documentsTab = ref('charges');
const search = ref('');
const selectedPeriodId = ref(null);
const error = ref('');
const notice = ref('');
const dialog = ref(null);
const dialogError = ref('');
const fieldErrors = ref({});
const confirmAction = ref(null);
const confirming = ref(false);
const propertyFilter = ref('all');
const propertySort = ref('code');
const paymentFilters = reactive({ search: '', bank: '', month: '', status: 'all' });
const paymentsPage = ref(1);
const expenseFilters = reactive({ search: '', bank: '', fund: 'all', month: '' });
const expensesPage = ref(1);
const chargeFilters = reactive({ search: '', periodId: '' });
const chargesPage = ref(1);
const deliveryFilters = reactive({ search: '', status: 'all' });
const deliveriesPage = ref(1);
const PAGE_SIZE = 25;
const CHARGES_PAGE_SIZE = 30;
const form = reactive({});
const login = reactive({ email: '', password: '', remember: false });
const showLoginPassword = ref(false);
const copiedInvitation = ref(false);
const invitationInputRef = ref(null);
const accounts = ref([]);
const availablePermissions = ref(Object.keys(permissionLabels));
const statement = ref(null);
const attachmentFile = ref(null);
const workspace = reactive({
    dashboard: {}, properties: [], people: [], occupancies: [], periods: [], items: [],
    banks: [], payments: [], submissions: [], expenses: [], templates: [], rates: [], settings: {},
    charges: [], deliveries: [], fund_openings: [], audit: [], mail_mode: 'log',
});

const can = (permission) => !permission || user.value?.capabilities?.includes(permission);
const visibleNavigation = computed(() => navigation.filter((item) => can(item.permission)));
const currentNavigation = computed(() => navigation.find((item) => item.id === page.value) ?? navigation[0]);
const selectedPeriod = computed(() => workspace.periods.find((period) => period.id === Number(selectedPeriodId.value)));
const periodItems = computed(() => workspace.items.filter((item) => item.financial_period_id === selectedPeriod.value?.id));
const activeOccupancies = computed(() => workspace.occupancies.filter((occupancy) => {
    const today = localDate();
    return String(occupancy.starts_on).slice(0, 10) <= today && (!occupancy.ends_on || String(occupancy.ends_on).slice(0, 10) >= today);
}));
const periodSummary = computed(() => {
    if (!selectedPeriod.value) return {};
    if (selectedPeriod.value.status === 'issued') return selectedPeriod.value;

    const net = periodItems.value.reduce((sum, item) => sum + Number(item.amount_usd_cents), 0);
    const reserve = Math.round(net * selectedPeriod.value.reserve_basis_points / 10000);
    const total = net + reserve;
    const unit = Math.round(total / 90);

    return {
        net_usd_cents: net,
        reserve_usd_cents: reserve,
        total_usd_cents: total,
        unit_charge_usd_cents: unit,
        rounding_adjustment_usd_cents: unit * 90 - total,
    };
});
const rateEquivalentCents = computed(() => {
    if (!(Number(form.rate) > 0)) return 0;
    return Math.round(Number(form.amount_bs || 0) / Number(form.rate) * 100);
});
const splitCents = computed(() => (form.splits ?? []).reduce((total, split) => total + Math.round(Number(split.amount_usd || 0) * 100), 0));
const searchedProperties = computed(() => workspace.properties.filter((property) => {
    const related = activeOccupancies.value.filter((occupancy) => occupancy.property_id === property.id);
    const names = related.map((occupancy) => personName(occupancy.person_id)).join(' ');
    return `${property.code} ${names}`.toLowerCase().includes(search.value.toLowerCase());
}));
const propertyFilterCounts = computed(() => {
    const all = searchedProperties.value;
    return {
        all: all.length,
        debt: all.filter((p) => p.active && balanceFor(p) > 0).length,
        solvent: all.filter((p) => p.active && balanceFor(p) <= 0).length,
        rented: all.filter((p) => p.occupancy_status === 'rented').length,
        inactive: all.filter((p) => !p.active).length,
    };
});
const filteredProperties = computed(() => {
    const list = searchedProperties.value.filter((property) => {
        if (propertyFilter.value === 'debt') return property.active && balanceFor(property) > 0;
        if (propertyFilter.value === 'solvent') return property.active && balanceFor(property) <= 0;
        if (propertyFilter.value === 'rented') return property.occupancy_status === 'rented';
        if (propertyFilter.value === 'inactive') return !property.active;
        return true;
    });
    if (propertySort.value === 'debt_desc') {
        return [...list].sort((a, b) => balanceFor(b) - balanceFor(a) || a.code.localeCompare(b.code));
    }
    if (propertySort.value === 'credit_desc') {
        return [...list].sort((a, b) => balanceFor(a) - balanceFor(b) || a.code.localeCompare(b.code));
    }
    return list;
});
const filteredPeople = computed(() => workspace.people.filter((person) => `${person.name} ${person.identity_number} ${person.email}`.toLowerCase().includes(search.value.toLowerCase())));
const pendingSubmissionsCount = computed(() => workspace.submissions.filter((item) => item.status === 'pending').length);
const solvencyStats = computed(() => {
    const active = workspace.properties.filter((property) => property.active);
    const solvent = active.filter((property) => balanceFor(property) <= 0).length;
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
const paymentMonths = computed(() => monthList(workspace.payments, 'paid_on'));
const filteredPayments = computed(() => workspace.payments.filter((payment) => {
    const query = paymentFilters.search.trim().toLowerCase();
    if (query && !String(payment.reference ?? '').toLowerCase().includes(query)) return false;
    if (paymentFilters.bank && String(payment.bank_account_id) !== String(paymentFilters.bank)) return false;
    if (paymentFilters.month && !String(payment.paid_on ?? '').startsWith(paymentFilters.month)) return false;
    const isVoid = ['void', 'voided'].includes(payment.status);
    if (paymentFilters.status === 'posted' && isVoid) return false;
    if (paymentFilters.status === 'voided' && !isVoid) return false;
    return true;
}));
const paymentsTotalPages = computed(() => Math.max(1, Math.ceil(filteredPayments.value.length / PAGE_SIZE)));
const paginatedPayments = computed(() => filteredPayments.value.slice((paymentsPage.value - 1) * PAGE_SIZE, paymentsPage.value * PAGE_SIZE));

const expenseMonths = computed(() => monthList(workspace.expenses, 'paid_on'));
const filteredExpenses = computed(() => workspace.expenses.filter((expense) => {
    const query = expenseFilters.search.trim().toLowerCase();
    if (query && !`${expense.description} ${expense.reference ?? ''}`.toLowerCase().includes(query)) return false;
    if (expenseFilters.bank && String(expense.bank_account_id) !== String(expenseFilters.bank)) return false;
    if (expenseFilters.fund !== 'all' && expense.fund !== expenseFilters.fund) return false;
    if (expenseFilters.month && !String(expense.paid_on ?? '').startsWith(expenseFilters.month)) return false;
    return true;
}));
const expensesTotalPages = computed(() => Math.max(1, Math.ceil(filteredExpenses.value.length / PAGE_SIZE)));
const paginatedExpenses = computed(() => filteredExpenses.value.slice((expensesPage.value - 1) * PAGE_SIZE, expensesPage.value * PAGE_SIZE));

const filteredCharges = computed(() => workspace.charges.filter((charge) => {
    const query = chargeFilters.search.trim().toLowerCase();
    const code = propertyCode(charge.property_id).toLowerCase();
    const desc = String(charge.description ?? 'Cuota del condominio').toLowerCase();
    if (query && !`${code} ${desc}`.includes(query)) return false;
    if (chargeFilters.periodId && String(charge.financial_period_id) !== String(chargeFilters.periodId)) return false;
    return true;
}));
const chargesTotalPages = computed(() => Math.max(1, Math.ceil(filteredCharges.value.length / CHARGES_PAGE_SIZE)));
const paginatedCharges = computed(() => filteredCharges.value.slice((chargesPage.value - 1) * CHARGES_PAGE_SIZE, chargesPage.value * CHARGES_PAGE_SIZE));

const filteredDeliveries = computed(() => workspace.deliveries.filter((delivery) => {
    const query = deliveryFilters.search.trim().toLowerCase();
    const recipient = String(delivery.recipient ?? delivery.email ?? delivery.to_email ?? '').toLowerCase();
    if (query && !`${delivery.subject ?? ''} ${recipient}`.toLowerCase().includes(query)) return false;
    if (deliveryFilters.status !== 'all' && delivery.status !== deliveryFilters.status) return false;
    return true;
}));
const deliveriesTotalPages = computed(() => Math.max(1, Math.ceil(filteredDeliveries.value.length / PAGE_SIZE)));
const paginatedDeliveries = computed(() => filteredDeliveries.value.slice((deliveriesPage.value - 1) * PAGE_SIZE, deliveriesPage.value * PAGE_SIZE));

watch(paymentFilters, () => { paymentsPage.value = 1; });
watch(expenseFilters, () => { expensesPage.value = 1; });
watch(chargeFilters, () => { chargesPage.value = 1; });
watch(deliveryFilters, () => { deliveriesPage.value = 1; });
const recentMovements = computed(() => [
    ...workspace.payments.map((payment) => ({ ...payment, type: 'payment', label: `Transferencia ${payment.reference}`, direction: 'in' })),
    ...workspace.expenses.map((expense) => ({ ...expense, type: 'expense', label: expense.description, direction: 'out' })),
].sort((a, b) => String(b.paid_on).localeCompare(String(a.paid_on)) || b.id - a.id).slice(0, 6));
const maximumCashFlow = computed(() => Math.max(Number(workspace.dashboard.collected_month_bs_cents || 0), Number(workspace.dashboard.spent_month_bs_cents || 0), 1));
const currentDateLabel = new Intl.DateTimeFormat('es-VE', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'America/Caracas' }).format(new Date());

function personName(id) {
    return workspace.people.find((person) => person.id === Number(id))?.name ?? 'Sin asignar';
}

function propertyCode(id) {
    return workspace.properties.find((property) => property.id === Number(id))?.code ?? '—';
}

function bankName(id) {
    return workspace.banks.find((bank) => bank.id === Number(id))?.name ?? '—';
}

function occupantsFor(propertyId, relationship) {
    return activeOccupancies.value
        .filter((occupancy) => occupancy.property_id === propertyId && (!relationship || occupancy.relationship === relationship))
        .map((occupancy) => personName(occupancy.person_id)).join(', ') || 'Sin asignar';
}

function balanceFor(property) {
    return Number(property.balance_usd_cents ?? property.debt_usd_cents ?? 0);
}

function chargeTotal(charge) {
    return Number(charge.principal_usd_cents ?? 0) + Number(charge.reserve_usd_cents ?? 0);
}

function setForm(values) {
    Object.keys(form).forEach((key) => delete form[key]);
    Object.assign(form, values);
}

function openDialog(kind, title, path, values, options = {}) {
    dialogError.value = '';
    fieldErrors.value = {};
    copiedInvitation.value = false;
    setForm(values);
    dialog.value = { kind, title, path, method: 'POST', ...options };
}

async function copyInvitationUrl() {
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

function openProperty(property = null) {
    openDialog('property', property ? 'Editar inmueble' : 'Agregar inmueble', `/api/properties${property ? `/${property.id}` : ''}`, {
        code: property?.code ?? '', occupancy_status: property?.occupancy_status ?? 'occupied', active: property?.active ?? true,
    }, { method: property ? 'PUT' : 'POST' });
}

function openPerson(person = null) {
    openDialog('person', person ? 'Editar persona' : 'Agregar persona', `/api/people${person ? `/${person.id}` : ''}`, {
        name: person?.name ?? '', identity_number: person?.identity_number ?? '', email: person?.email ?? '', phone: person?.phone ?? '',
    }, { method: person ? 'PUT' : 'POST' });
}

function openOccupancy(occupancy = null) {
    openDialog('occupancy', occupancy ? 'Editar relación con inmueble' : 'Vincular persona e inmueble', `/api/occupancies${occupancy ? `/${occupancy.id}` : ''}`, {
        property_id: occupancy?.property_id ?? '', person_id: occupancy?.person_id ?? '', relationship: occupancy?.relationship ?? 'owner',
        starts_on: occupancy?.starts_on?.slice(0, 10) ?? localDate(), ends_on: occupancy?.ends_on?.slice(0, 10) ?? '',
    }, { method: occupancy ? 'PUT' : 'POST' });
}

function openOpening(property) {
    openDialog('opening', `Saldo inicial · ${property.code}`, `/api/properties/${property.id}/opening`, { amount_usd: '', date: localDate() });
}

function openPeriod() {
    openDialog('period', 'Preparar un nuevo período', '/api/periods', { month: localDate().slice(0, 7), reserve_percentage: 10 });
}

function openItem(item = null) {
    openDialog('item', item ? 'Editar concepto del período' : 'Agregar concepto al período', item ? `/api/items/${item.id}` : `/api/periods/${selectedPeriod.value.id}/items`, {
        description: item?.description ?? '', category: item?.category ?? 'sector_fixed', amount_usd: item ? decimalAmount(item.amount_usd_cents) : '', is_provision: item?.is_provision ?? false,
        service_date: item?.service_date?.slice(0, 10) ?? '',
    }, { method: item ? 'PUT' : 'POST' });
}

function openTemplate(template = null) {
    openDialog('template', template ? 'Editar gasto habitual' : 'Agregar gasto habitual', `/api/templates${template ? `/${template.id}` : ''}`, {
        description: template?.description ?? '', category: template?.category ?? 'sector_fixed', amount_usd: template ? decimalAmount(template.amount_usd_cents) : '',
        recurring: template?.recurring ?? true, active: template?.active ?? true, is_provision: template?.is_provision ?? false,
    }, { method: template ? 'PUT' : 'POST' });
}

function openBank() {
    openDialog('bank', 'Agregar cuenta bancaria', '/api/banks', { name: '', opening_balance_bs: '0.00' });
}

function openFund() {
    openDialog('fund', 'Registrar apertura de fondo', '/api/funds/opening', { fund: 'reserve', amount_usd: '', date: localDate() });
}

function openAttachment(item) {
    attachmentFile.value = null;
    openDialog('attachment', `Comprobante · ${item.description}`, `/api/items/${item.id}/attachment`, {}, { submitLabel: 'Guardar comprobante' });
}

function openRate() {
    openDialog('rate', 'Registrar tasa de cambio', '/api/rates', { date: localDate(), rate: '', reason: '' });
}

function openSettings() {
    openDialog('settings', 'Configuración del condominio', '/api/settings', {
        condominium_name: workspace.settings.condominium_name ?? '', rif: workspace.settings.rif ?? '',
        contact_email: workspace.settings.contact_email ?? '', bank_instructions: workspace.settings.bank_instructions ?? '',
        notes: workspace.settings.notes ?? '',
    }, { method: 'PUT', wide: true });
}

function openAudit() {
    openDialog('audit', 'Registro de actividad', '', {}, { readonly: true, wide: true });
}

function paymentDefaults() {
    const storedRate = workspace.rates.find((rate) => rate.date?.slice(0, 10) === localDate());
    return {
        bank_account_id: workspace.banks.find((bank) => bank.active)?.id ?? '', paid_on: localDate(), amount_bs: '',
        rate: storedRate ? Number(storedRate.rate_micros) / 1000000 : '', rate_date: localDate(),
        rate_source: storedRate?.source ?? '', rate_reference_date: storedRate?.reference_date ?? localDate(),
        reference: '', idempotency_key: crypto.randomUUID(),
    };
}

function openPayment(propertyId = '') {
    openDialog('payment', 'Registrar transferencia recibida', '/api/payments', {
        ...paymentDefaults(), splits: [{ property_id: propertyId, amount_usd: '' }],
    }, { wide: true });
}

function openExpense() {
    openDialog('expense', 'Registrar pago de un gasto', '/api/expenses', {
        ...paymentDefaults(), description: '', fund: 'operating', period_item_id: '',
    }, { wide: true });
}

function openVoid(kind, record) {
    openDialog('void', 'Anular operación', `/api/${kind}/${record.id}/void`, { reason: '' }, { submitLabel: 'Confirmar anulación' });
}

function openCommunication(period = null) {
    openDialog('communication', 'Preparar correo', '/api/communications', {
        subject: period ? `Aviso de cobro · ${displayMonth(period.month)}` : '',
        body: period ? `Estimado vecino:\n\nAdjuntamos el aviso de cobro correspondiente a ${displayMonth(period.month)}. El pago se realiza en bolívares a la tasa BCV del día de la transferencia.\n\nAdministración del Sector C` : '',
        property_ids: [], kind: period ? 'notice' : 'announcement', period_id: period?.id ?? '',
    }, { wide: true, submitLabel: 'Preparar envío' });
}

function openUser(account = null) {
    openDialog('user', account ? 'Editar usuario' : 'Agregar usuario', `/api/users${account ? `/${account.id}` : ''}`, {
        name: account?.name ?? '', email: account?.email ?? '', role: account?.role ?? 'assistant', active: account?.active ?? true,
        manages_administrators: account?.manages_administrators ?? false,
        permissions: [...(account?.permissions ?? [])], property_ids: [...(account?.property_ids ?? [])],
    }, { method: account ? 'PUT' : 'POST', wide: true, pending: account?.activation_pending, submitLabel: account ? 'Guardar' : 'Crear invitación' });
}

async function loadWorkspace() {
    if (user.value?.role === 'resident') return;
    const data = await api('/api/workspace');
    Object.assign(workspace, data);
    if (data.user) user.value = data.user;
    if (!selectedPeriodId.value && workspace.periods.length) selectedPeriodId.value = workspace.periods[0].id;
}

async function loadUsers() {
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

function closeMobileMenu() {
    mobileMenu.value = false;
    mobileMenuButtonRef.value?.focus();
}

function onGlobalKeydown(event) {
    if (event.key === 'Escape' && mobileMenu.value) {
        closeMobileMenu();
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
        await loadWorkspace();
        if (page.value === 'users') await loadUsers();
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
    propertyFilter.value = 'all';
    mobileMenu.value = false;
    error.value = '';
    if (id === 'documents' && !can('finance.view')) documentsTab.value = 'reports';
    if (id === 'users') {
        try { await loadUsers(); } catch (failure) { error.value = failure.message; }
    }
}

async function signIn() {
    busy.value = true;
    error.value = '';
    try {
        const data = await api('/api/login', { method: 'POST', body: login });
        user.value = data.user;
        login.password = '';
        showLoginPassword.value = false;
        await loadWorkspace();
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

async function signOut() {
    try {
        await api('/api/logout', { method: 'POST' });
        user.value = null;
        page.value = 'home';
        error.value = '';
        notice.value = '';
    } catch (failure) {
        error.value = failure.message;
    }
}

async function saveDialog() {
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
        if (dialog.value.kind === 'period') selectedPeriodId.value = result.id;
        notice.value = result.message ?? 'La información se guardó correctamente.';
        dialog.value = null;
        if (result.invitation_url) openDialog('invitation', 'Invitación del residente', '', { url: result.invitation_url }, { readonly: true });
        await loadWorkspace();
        if (page.value === 'users') await loadUsers();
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

function requestConfirm(options) {
    confirmAction.value = { method: 'POST', confirmLabel: 'Confirmar', tone: 'primary', details: [], ...options };
}

async function executeConfirm() {
    if (!confirmAction.value || confirming.value) return;
    confirming.value = true;
    error.value = '';
    try {
        const result = await api(confirmAction.value.path, { method: confirmAction.value.method });
        notice.value = result.message ?? 'Operación completada.';
        confirmAction.value = null;
        await loadWorkspace();
    } catch (failure) {
        error.value = failure.message;
        confirmAction.value = null;
    } finally {
        confirming.value = false;
    }
}

async function runAction(path, method = 'POST') {
    busy.value = true;
    error.value = '';
    try {
        const result = await api(path, { method });
        notice.value = result.message ?? 'Operación completada.';
        await loadWorkspace();
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

async function fetchRate() {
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

async function viewStatement(property) {
    error.value = '';
    try {
        statement.value = await api(`/api/properties/${property.id}/statement`);
        openDialog('statement', `Estado de cuenta · ${property.code}`, '', { property_id: property.id }, { readonly: true, wide: true });
    } catch (failure) {
        error.value = failure.message;
    }
}

watch(() => [form.amount_bs, form.rate], () => {
    if (dialog.value?.kind === 'payment' && form.splits?.length === 1) {
        form.splits[0].amount_usd = decimalAmount(rateEquivalentCents.value);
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
    if (!storedRate && date <= localDate()) fetchRate();
});

onMounted(async () => {
    window.addEventListener('keydown', onGlobalKeydown);
    if (accessPage) return;
    try {
        const data = await api('/api/me');
        user.value = data.user;
        await loadWorkspace();
    } catch (failure) {
        if (failure.status !== 401) error.value = failure.message;
    } finally {
        loading.value = false;
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    document.body.style.overflow = '';
});
</script>

<template>
    <AccesoCuenta v-if="accessPage" />
    <div v-else-if="loading" class="initial-loading" role="status" aria-live="polite">
        <MarcaCondominio compact />
        <span class="initial-loading-row">
            <LoaderCircle class="spin" :size="20" aria-hidden="true" />
            <span>Cargando el condominio…</span>
        </span>
    </div>
    <main v-else-if="!user" class="login-screen">
        <section class="login-intro">
            <MarcaCondominio href="/" size="lg" />
            <div class="login-message">
                <span class="eyebrow">
                    SECTOR C
                </span>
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
                Gestión del condominio · Terrazas del Atlántico
            </p>
        </section>
        <section class="login-form-panel">
            <form class="login-form" :aria-busy="busy || undefined" @submit.prevent="signIn">
                <span class="login-icon" aria-hidden="true">
                    <Leaf :size="25" />
                </span>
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
                            :type="showLoginPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                            placeholder="Ingresa tu contraseña"
                        />
                        <button
                            type="button"
                            class="icon-button password-toggle"
                            :aria-label="showLoginPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                            :aria-pressed="String(showLoginPassword)"
                            @click="showLoginPassword = !showLoginPassword"
                        >
                            <EyeOff v-if="showLoginPassword" :size="17" aria-hidden="true" />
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
    <PortalResidente v-else-if="user.role === 'resident'" :user="user" :session-error="error" @logout="signOut" />
    <div v-else class="app-shell">
        <a href="#workspace-main" class="skip-link">Ir al contenido principal</a>
        <button v-if="mobileMenu" type="button" class="menu-overlay" aria-label="Cerrar menú" @click="closeMobileMenu">
        </button>
        <aside id="app-sidebar" class="sidebar" :class="{ 'is-open': mobileMenu }">
            <div class="sidebar-header">
                <MarcaCondominio href="#" @click.prevent="navigate('home')" />
                <button
                    type="button"
                    class="icon-button sidebar-close-button"
                    aria-label="Cerrar menú"
                    @click="closeMobileMenu"
                >
                    <X :size="20" aria-hidden="true" />
                </button>
            </div>
            <div class="sidebar-context">
                <span class="context-dot" aria-hidden="true">
                </span>
                Administración · Sector C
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
                    </div>
                    <button type="button" class="logout-button" aria-label="Cerrar sesión" @click="signOut">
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
                    <span>
                        Sector C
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
                        @click="openSettings"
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
                        <button v-if="can('payments.manage')" type="button" class="button primary" @click="openPayment()">
                            <Plus :size="18" aria-hidden="true" />
                            Registrar pago
                        </button>
                    </div>
                    <div v-if="can('payments.view') && pendingSubmissionsCount > 0" class="action-banner" role="status">
                        <div class="action-banner-body">
                            <Clock :size="20" aria-hidden="true" />
                            <div>
                                <strong>
                                    {{ pendingSubmissionsCount === 1 ? '1 transferencia por verificar' : `${pendingSubmissionsCount} transferencias por verificar` }}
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
                                {{ formatMoney(workspace.dashboard.bank_bs_cents, 'VES') }}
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
                                {{ formatMoney(workspace.dashboard.receivable_usd_cents) }}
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
                                {{ formatMoney(workspace.dashboard.reserve_usd_cents) }}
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
                                {{ formatMoney(workspace.dashboard.credits_usd_cents) }}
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
                                    {{ displayMonth(localDate()) }}
                                </span>
                            </div>
                            <div class="cash-flow">
                                <div class="cash-row">
                                    <div>
                                        <span class="legend-dot incoming" aria-hidden="true">
                                        </span>
                                        Cobrado
                                        <strong>
                                            {{ formatMoney(workspace.dashboard.collected_month_bs_cents, 'VES') }}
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
                                            {{ formatMoney(workspace.dashboard.spent_month_bs_cents, 'VES') }}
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
                            <div v-if="can('finance.view') && solvencyStats.active > 0" class="solvency-meter">
                                <div class="solvency-bar-header">
                                    <span>Tasa de solvencia del sector</span>
                                    <strong>{{ solvencyStats.rate }} % al día</strong>
                                </div>
                                <div
                                    class="bar-track"
                                    role="progressbar"
                                    aria-label="Inmuebles solventes"
                                    :aria-valuenow="solvencyStats.rate"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                >
                                    <div class="bar incoming" :style="{ width: `${solvencyStats.rate}%` }"></div>
                                </div>
                                <p class="solvency-subtext">
                                    {{ solvencyStats.solvent }} al día · {{ solvencyStats.withDebt }} con saldo pendiente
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
                        <div v-if="recentMovements.length" class="table-scroll">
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
                                        v-for="movement in recentMovements"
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
                                            {{ displayDate(movement.paid_on) }}
                                        </td>
                                        <td>
                                            {{ bankName(movement.bank_account_id) }}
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
                                            {{ formatMoney(movement.amount_bs_cents, 'VES') }}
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
                                SECTOR C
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
                                v-if="communityTab === 'properties'"
                                type="button"
                                class="button primary"
                                @click="openProperty()"
                            >
                                <Plus :size="18" aria-hidden="true" />
                                Agregar inmueble
                            </button>
                            <button v-if="communityTab === 'people'" type="button" class="button primary" @click="openPerson()">
                                <Plus :size="18" aria-hidden="true" />
                                Agregar persona
                            </button>
                            <button
                                v-if="communityTab === 'census'"
                                type="button"
                                class="button primary"
                                @click="openOccupancy()"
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
                                :aria-selected="String(communityTab === 'properties')"
                                :class="{ active: communityTab === 'properties' }"
                                @click="communityTab = 'properties'"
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
                                :aria-selected="String(communityTab === 'people')"
                                :class="{ active: communityTab === 'people' }"
                                @click="communityTab = 'people'"
                                @keydown="handleTabKeydown"
                            >
                                Personas
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="String(communityTab === 'census')"
                                :class="{ active: communityTab === 'census' }"
                                @click="communityTab = 'census'"
                                @keydown="handleTabKeydown"
                            >
                                Censo e historial
                            </button>
                        </div>
                        <div v-if="communityTab !== 'census'" class="search-input">
                            <Search :size="17" aria-hidden="true" />
                            <input
                                v-model="search"
                                type="search"
                                :placeholder="communityTab === 'properties' ? 'Buscar TH o persona' : 'Buscar nombre o identificación'"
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
                        <div v-if="communityTab === 'properties'" class="filter-toolbar">
                            <div class="filter-chips" role="group" aria-label="Filtrar inmuebles">
                                <button type="button" class="filter-chip" :class="{ active: propertyFilter === 'all' }" @click="propertyFilter = 'all'">
                                    Todos <span class="filter-chip-count">{{ propertyFilterCounts.all }}</span>
                                </button>
                                <button v-if="can('finance.view')" type="button" class="filter-chip" :class="{ active: propertyFilter === 'debt' }" @click="propertyFilter = 'debt'">
                                    Con deuda <span class="filter-chip-count">{{ propertyFilterCounts.debt }}</span>
                                </button>
                                <button v-if="can('finance.view')" type="button" class="filter-chip" :class="{ active: propertyFilter === 'solvent' }" @click="propertyFilter = 'solvent'">
                                    Solventes <span class="filter-chip-count">{{ propertyFilterCounts.solvent }}</span>
                                </button>
                                <button type="button" class="filter-chip" :class="{ active: propertyFilter === 'rented' }" @click="propertyFilter = 'rented'">
                                    Alquilados <span class="filter-chip-count">{{ propertyFilterCounts.rented }}</span>
                                </button>
                                <button v-if="propertyFilterCounts.inactive" type="button" class="filter-chip" :class="{ active: propertyFilter === 'inactive' }" @click="propertyFilter = 'inactive'">
                                    Inactivos <span class="filter-chip-count">{{ propertyFilterCounts.inactive }}</span>
                                </button>
                            </div>
                            <div class="filter-controls">
                                <span class="filter-meta">Mostrando {{ filteredProperties.length }} de {{ workspace.properties.length }}</span>
                                <select v-if="can('finance.view')" v-model="propertySort" class="sort-select" aria-label="Ordenar inmuebles">
                                    <option value="code">Orden: Código TH</option>
                                    <option value="debt_desc">Orden: Mayor deuda</option>
                                    <option value="credit_desc">Orden: Mayor saldo a favor</option>
                                </select>
                            </div>
                        </div>
                        <div v-if="communityTab === 'properties'" class="table-scroll">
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
                                    <tr v-for="property in filteredProperties" :key="property.id">
                                        <td>
                                            <strong class="property-code">
                                                {{ property.code }}
                                            </strong>
                                        </td>
                                        <td>
                                            {{ occupantsFor(property.id, 'owner') }}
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
                                                :class="balanceFor(property) > 0 ? 'amount-due' : balanceFor(property) < 0 ? 'amount-credit' : 'amount-settled'"
                                            >
                                                {{ formatMoney(Math.abs(balanceFor(property))) }}
                                            </span>
                                            <small v-if="balanceFor(property) < 0" class="cell-subtext">
                                                A favor
                                            </small>
                                            <small v-else-if="balanceFor(property) === 0" class="cell-subtext">
                                                Al día
                                            </small>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('finance.view')"
                                                    type="button"
                                                    class="text-button"
                                                    @click="viewStatement(property)"
                                                >
                                                    Ver cuenta
                                                </button>
                                                <button
                                                    v-if="can('community.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    :aria-label="`Editar ${property.code}`"
                                                    @click="openProperty(property)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                                <button
                                                    v-if="can('finance.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    :aria-label="`Saldo inicial de ${property.code}`"
                                                    title="Saldo inicial"
                                                    @click="openOpening(property)"
                                                >
                                                    <Banknote :size="17" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!filteredProperties.length">
                                        <td :colspan="can('finance.view') ? 6 : 5" class="empty-cell">
                                            <div class="empty-inline">
                                                <span v-if="workspace.properties.length">
                                                    No hay inmuebles que coincidan con los filtros actuales.
                                                </span>
                                                <span v-else>
                                                    Todavía no hay inmuebles registrados en este sector.
                                                </span>
                                                <button
                                                    v-if="workspace.properties.length && (search || propertyFilter !== 'all')"
                                                    type="button"
                                                    class="button secondary small-button"
                                                    @click="search = ''; propertyFilter = 'all'"
                                                >
                                                    Limpiar filtros
                                                </button>
                                                <button
                                                    v-else-if="!workspace.properties.length && can('community.manage')"
                                                    type="button"
                                                    class="button primary small-button"
                                                    @click="openProperty()"
                                                >
                                                    Agregar inmueble
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="communityTab === 'people'" class="table-scroll">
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
                                    <tr v-for="person in filteredPeople" :key="person.id">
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
                                                    @click="openPerson(person)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!filteredPeople.length">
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
                                                    @click="openPerson()"
                                                >
                                                    Agregar persona
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="communityTab === 'census'" class="table-scroll">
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
                                                {{ personName(occupancy.person_id) }}
                                            </strong>
                                        </td>
                                        <td>
                                            {{ propertyCode(occupancy.property_id) }}
                                        </td>
                                        <td>
                                            {{ relationshipLabels[occupancy.relationship] }}
                                        </td>
                                        <td>
                                            {{ displayDate(occupancy.starts_on) }}
                                        </td>
                                        <td>
                                            <span v-if="!occupancy.ends_on" class="badge green">
                                                Actual
                                            </span>
                                            <span v-else>
                                                {{ displayDate(occupancy.ends_on) }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="row-actions">
                                                <button
                                                    v-if="can('community.manage')"
                                                    type="button"
                                                    class="icon-button"
                                                    aria-label="Editar relación"
                                                    @click="openOccupancy(occupancy)"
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
                        <button v-if="can('finance.manage')" type="button" class="button primary" @click="openPeriod()">
                            <Plus :size="18" aria-hidden="true" />
                            Nuevo período
                        </button>
                    </div>
                    <div v-if="workspace.periods.length" class="period-selector">
                        <label>
                            Período
                            <select v-model="selectedPeriodId">
                                <option v-for="period in workspace.periods" :key="period.id" :value="period.id">
                                    {{ displayMonth(period.month) }}
                                    ·
                                    {{ period.status === 'draft' ? 'Borrador' : 'Emitido' }}
                                </option>
                            </select>
                        </label>
                        <span
                            v-if="selectedPeriod"
                            class="badge"
                            :class="selectedPeriod.status === 'draft' ? 'yellow' : 'green'"
                        >
                            {{ selectedPeriod.status === 'draft' ? 'Borrador editable' : 'Cuotas emitidas' }}
                        </span>
                    </div>
                    <template v-if="selectedPeriod">
                        <div class="stats-grid period-stats">
                            <article class="stat-card">
                                <div class="stat-top">
                                    <span>
                                        Base distribuible
                                    </span>
                                </div>
                                <strong>
                                    {{ formatMoney(periodSummary.net_usd_cents) }}
                                </strong>
                            </article>
                            <article class="stat-card">
                                <div class="stat-top">
                                    <span>
                                        Reserva ·
                                        {{ selectedPeriod.reserve_basis_points / 100 }}
                                        %
                                    </span>
                                </div>
                                <strong>
                                    {{ formatMoney(periodSummary.reserve_usd_cents) }}
                                </strong>
                            </article>
                            <article class="stat-card accent">
                                <div class="stat-top">
                                    <span>
                                        Alícuota por TH
                                    </span>
                                </div>
                                <strong>
                                    {{ formatMoney(periodSummary.unit_charge_usd_cents) }}
                                </strong>
                            </article>
                        </div>
                        <section class="panel">
                            <div class="panel-heading">
                                <h2>
                                    Conceptos de
                                    {{ displayMonth(selectedPeriod.month) }}
                                </h2>
                                <div
                                    v-if="selectedPeriod.status === 'draft' && can('finance.manage')"
                                    class="button-row"
                                >
                                    <button
                                        type="button"
                                        class="button secondary small-button"
                                        :disabled="busy"
                                        @click="runAction(`/api/periods/${selectedPeriod.id}/load-recurring`)"
                                    >
                                        <RefreshCw :size="15" aria-hidden="true" />
                                        Cargar habituales
                                    </button>
                                    <button type="button" class="button primary small-button" @click="openItem()">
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
                                                    v-if="selectedPeriod.status === 'draft' && can('finance.manage')"
                                                >
                                                    <span class="sr-only">
                                                        Acciones
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="item in periodItems.filter(item => item.category === category)"
                                                :key="item.id"
                                            >
                                                <td>
                                                    {{ item.description }}
                                                    <small v-if="item.service_date" class="cell-subtext">
                                                        Servicio ·
                                                        {{ displayDate(item.service_date) }}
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
                                                    {{ formatMoney(item.amount_usd_cents) }}
                                                </td>
                                                <td class="numeric muted">
                                                    {{ formatMoney(Number(item.amount_usd_cents) / 90) }}
                                                </td>
                                                <td
                                                    v-if="selectedPeriod.status === 'draft' && can('finance.manage')"
                                                >
                                                    <div class="row-actions">
                                                        <button
                                                            type="button"
                                                            class="icon-button"
                                                            aria-label="Adjuntar comprobante"
                                                            @click="openAttachment(item)"
                                                        >
                                                            <Paperclip :size="15" aria-hidden="true" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="icon-button"
                                                            aria-label="Editar concepto"
                                                            @click="openItem(item)"
                                                        >
                                                            <Pencil :size="15" aria-hidden="true" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="icon-button"
                                                            aria-label="Eliminar concepto"
                                                            :disabled="busy || confirming"
                                                            @click="requestConfirm({
                                                                title: 'Retirar concepto del borrador',
                                                                description: 'Este concepto dejará de incluirse en el cálculo del período actual.',
                                                                details: [
                                                                    { label: 'Concepto', value: item.description },
                                                                    { label: 'Categoría', value: categories[item.category] },
                                                                    { label: 'Importe', value: formatMoney(item.amount_usd_cents) },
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
                                            <tr v-if="!periodItems.some(item => item.category === category)">
                                                <td
                                                    :colspan="selectedPeriod.status === 'draft' ? 4 : 3"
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
                                        {{ formatMoney(periodSummary.total_usd_cents) }}
                                    </strong>
                                    <small class="muted">
                                        Ajuste de redondeo ·
                                        {{ formatMoney(periodSummary.rounding_adjustment_usd_cents) }}
                                    </small>
                                </div>
                                <div class="button-row">
                                    <button
                                        v-if="selectedPeriod.status === 'draft' && can('finance.manage')"
                                        type="button"
                                        class="button primary"
                                        :aria-busy="busy || confirming || undefined"
                                        :disabled="busy || confirming"
                                        @click="requestConfirm({
                                            title: `Publicar anticipo · ${displayMonth(selectedPeriod.month)}`,
                                            description: 'Se generarán las cuotas individuales para los 90 inmuebles y el período pasará a estado emitido.',
                                            details: [
                                                { label: 'Base distribuible', value: formatMoney(periodSummary.net_usd_cents) },
                                                { label: 'Fondo de reserva', value: formatMoney(periodSummary.reserve_usd_cents) },
                                                { label: 'Total del período', value: formatMoney(periodSummary.total_usd_cents) },
                                                { label: 'Alícuota por TH', value: formatMoney(periodSummary.unit_charge_usd_cents) },
                                            ],
                                            path: `/api/periods/${selectedPeriod.id}/issue`,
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
                                        v-if="selectedPeriod.status === 'issued' && can('communications.manage')"
                                        type="button"
                                        class="button primary"
                                        @click="openCommunication(selectedPeriod)"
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
                        <button v-if="can('finance.manage')" type="button" class="button primary" @click="openPeriod()">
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
                        <button v-if="can('payments.manage')" type="button" class="button primary" @click="openPayment()">
                            <Plus :size="18" aria-hidden="true" />
                            Registrar pago
                        </button>
                    </div>
                    <ReportesDePago :reports="workspace.submissions" :properties="workspace.properties" :banks="workspace.banks" :can-review="can('payments.manage')" @reviewed="message => { notice = message; refresh(); }" />
                    <section class="panel">
                        <div class="panel-heading">
                            <h2>Pagos acreditados y anulados</h2>
                            <span v-if="workspace.payments.length" class="filter-meta">
                                {{ filteredPayments.length }} de {{ workspace.payments.length }}
                            </span>
                        </div>
                        <div v-if="workspace.payments.length" class="table-filters">
                            <div class="search-input">
                                <Search :size="16" aria-hidden="true" />
                                <input v-model="paymentFilters.search" type="search" placeholder="Buscar referencia…" aria-label="Buscar pago por referencia" />
                            </div>
                            <select v-model="paymentFilters.bank" aria-label="Filtrar por cuenta bancaria">
                                <option value="">Todas las cuentas</option>
                                <option v-for="bank in workspace.banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                            </select>
                            <select v-model="paymentFilters.month" aria-label="Filtrar por mes">
                                <option value="">Todos los meses</option>
                                <option v-for="month in paymentMonths" :key="month" :value="month">{{ displayMonth(month) }}</option>
                            </select>
                            <select v-model="paymentFilters.status" aria-label="Filtrar por estado">
                                <option value="all">Todos los estados</option>
                                <option value="posted">Confirmados</option>
                                <option value="voided">Anulados</option>
                            </select>
                            <button
                                v-if="paymentFilters.search || paymentFilters.bank || paymentFilters.month || paymentFilters.status !== 'all'"
                                type="button"
                                class="button secondary small-button"
                                @click="Object.assign(paymentFilters, { search: '', bank: '', month: '', status: 'all' })"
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
                                    <tr v-for="payment in paginatedPayments" :key="payment.id">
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
                                            {{ displayDate(payment.paid_on) }}
                                        </td>
                                        <td>
                                            {{ bankName(payment.bank_account_id) }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatMoney(payment.amount_bs_cents, 'VES') }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatMoney(payment.amount_usd_cents) }}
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
                                                    @click="openVoid('payments', payment)"
                                                >
                                                    <X :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!filteredPayments.length">
                                        <td colspan="7" class="empty-cell">
                                            {{ workspace.payments.length ? 'No hay pagos que coincidan con los filtros.' : 'Los pagos registrados aparecerán aquí con su referencia y tasa de cambio.' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="filteredPayments.length > PAGE_SIZE" class="table-pagination">
                            <span class="pagination-info">Página {{ paymentsPage }} de {{ paymentsTotalPages }} · {{ filteredPayments.length }} registros</span>
                            <div class="button-row">
                                <button type="button" class="button secondary small-button" :disabled="paymentsPage <= 1" @click="paymentsPage--">Anterior</button>
                                <button type="button" class="button secondary small-button" :disabled="paymentsPage >= paymentsTotalPages" @click="paymentsPage++">Siguiente</button>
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
                                v-if="treasuryTab === 'expenses'"
                                type="button"
                                class="button primary"
                                @click="openExpense()"
                            >
                                <Plus :size="18" aria-hidden="true" />
                                Registrar gasto pagado
                            </button>
                            <button v-if="treasuryTab === 'banks'" type="button" class="button primary" @click="openBank()">
                                <Plus :size="18" aria-hidden="true" />
                                Agregar cuenta
                            </button>
                            <button v-if="treasuryTab === 'funds'" type="button" class="button primary" @click="openFund()">
                                <Plus :size="18" aria-hidden="true" />
                                Apertura de fondo
                            </button>
                        </div>
                        <button
                            v-if="treasuryTab === 'rates' && can('finance.manage')"
                            type="button"
                            class="button primary"
                            @click="openRate()"
                        >
                            <Plus :size="18" aria-hidden="true" />
                            Registrar tasa
                        </button>
                        <button
                            v-if="treasuryTab === 'templates' && can('finance.manage')"
                            type="button"
                            class="button primary"
                            @click="openTemplate()"
                        >
                            <Plus :size="18" aria-hidden="true" />
                            Agregar concepto
                        </button>
                    </div>
                    <div class="tabs section-tabs" role="tablist" aria-label="Secciones de tesorería">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(treasuryTab === 'expenses')"
                            :class="{ active: treasuryTab === 'expenses' }"
                            @click="treasuryTab = 'expenses'"
                            @keydown="handleTabKeydown"
                        >
                            Gastos pagados
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(treasuryTab === 'banks')"
                            :class="{ active: treasuryTab === 'banks' }"
                            @click="treasuryTab = 'banks'"
                            @keydown="handleTabKeydown"
                        >
                            Cuentas bancarias
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(treasuryTab === 'funds')"
                            :class="{ active: treasuryTab === 'funds' }"
                            @click="treasuryTab = 'funds'"
                            @keydown="handleTabKeydown"
                        >
                            Fondos
                        </button>
                        <button
                            v-if="can('finance.manage')"
                            type="button"
                            role="tab"
                            :aria-selected="String(treasuryTab === 'templates')"
                            :class="{ active: treasuryTab === 'templates' }"
                            @click="treasuryTab = 'templates'"
                            @keydown="handleTabKeydown"
                        >
                            Gastos habituales
                        </button>
                        <button
                            v-if="can('finance.view')"
                            type="button"
                            role="tab"
                            :aria-selected="String(treasuryTab === 'rates')"
                            :class="{ active: treasuryTab === 'rates' }"
                            @click="treasuryTab = 'rates'"
                            @keydown="handleTabKeydown"
                        >
                            Tasas de cambio
                        </button>
                    </div>
                    <section v-if="treasuryTab === 'expenses'" class="panel">
                        <div class="panel-heading">
                            <h2>Gastos pagados</h2>
                            <span v-if="workspace.expenses.length" class="filter-meta">
                                {{ filteredExpenses.length }} de {{ workspace.expenses.length }}
                            </span>
                        </div>
                        <div v-if="workspace.expenses.length" class="table-filters">
                            <div class="search-input">
                                <Search :size="16" aria-hidden="true" />
                                <input v-model="expenseFilters.search" type="search" placeholder="Buscar concepto o referencia…" aria-label="Buscar gasto" />
                            </div>
                            <select v-model="expenseFilters.bank" aria-label="Filtrar gasto por cuenta">
                                <option value="">Todas las cuentas</option>
                                <option v-for="bank in workspace.banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                            </select>
                            <select v-model="expenseFilters.fund" aria-label="Filtrar por fondo">
                                <option value="all">Todos los fondos</option>
                                <option v-for="(label, value) in fundLabels" :key="value" :value="value">{{ label }}</option>
                            </select>
                            <select v-model="expenseFilters.month" aria-label="Filtrar gasto por mes">
                                <option value="">Todos los meses</option>
                                <option v-for="month in expenseMonths" :key="month" :value="month">{{ displayMonth(month) }}</option>
                            </select>
                            <button
                                v-if="expenseFilters.search || expenseFilters.bank || expenseFilters.fund !== 'all' || expenseFilters.month"
                                type="button"
                                class="button secondary small-button"
                                @click="Object.assign(expenseFilters, { search: '', bank: '', fund: 'all', month: '' })"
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
                                    <tr v-for="expense in paginatedExpenses" :key="expense.id">
                                        <td>
                                            <strong>
                                                {{ expense.description }}
                                            </strong>
                                            <small class="cell-subtext">
                                                {{ bankName(expense.bank_account_id) }}
                                                ·
                                                {{ expense.reference }}
                                            </small>
                                        </td>
                                        <td>
                                            {{ displayDate(expense.paid_on) }}
                                        </td>
                                        <td>
                                            {{ fundLabels[expense.fund] }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatMoney(expense.amount_bs_cents, 'VES') }}
                                        </td>
                                        <td class="numeric">
                                            {{ formatMoney(expense.amount_usd_cents) }}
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
                                                    @click="openVoid('expenses', expense)"
                                                >
                                                    <X :size="16" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!filteredExpenses.length">
                                        <td colspan="7" class="empty-cell">
                                            {{ workspace.expenses.length ? 'No hay gastos que coincidan con los filtros.' : 'Registra los pagos realizados a servicios y proveedores.' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="filteredExpenses.length > PAGE_SIZE" class="table-pagination">
                            <span class="pagination-info">Página {{ expensesPage }} de {{ expensesTotalPages }} · {{ filteredExpenses.length }} registros</span>
                            <div class="button-row">
                                <button type="button" class="button secondary small-button" :disabled="expensesPage <= 1" @click="expensesPage--">Anterior</button>
                                <button type="button" class="button secondary small-button" :disabled="expensesPage >= expensesTotalPages" @click="expensesPage++">Siguiente</button>
                            </div>
                        </div>
                    </section>
                    <div v-if="treasuryTab === 'banks'" class="bank-grid">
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
                                {{ formatMoney(bank.balance_bs_cents ?? workspace.dashboard.accounts?.find(account => account.id === bank.id)?.balance_bs_cents ?? bank.opening_balance_bs_cents, 'VES') }}
                            </strong>
                            <p class="bank-opening">
                                Apertura ·
                                {{ formatMoney(bank.opening_balance_bs_cents, 'VES') }}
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
                    <div v-if="treasuryTab === 'funds'" class="fund-grid">
                        <article class="panel fund-card">
                            <ShieldCheck :size="24" />
                            <h2>
                                Fondo de reserva
                            </h2>
                            <strong>
                                {{ formatMoney(workspace.dashboard.reserve_usd_cents) }}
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
                                {{ formatMoney(workspace.dashboard.provision_usd_cents) }}
                            </strong>
                            <p>
                                Saldo registrado para conceptos provisionados.
                            </p>
                        </article>
                    </div>
                    <section v-if="treasuryTab === 'templates'" class="panel">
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
                                            {{ formatMoney(template.amount_usd_cents) }}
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
                                                    @click="openTemplate(template)"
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
                <section v-if="page === 'treasury' && treasuryTab === 'rates'" class="panel">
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
                                        {{ displayDate(rate.date) }}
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
                                        {{ displayDate(rate.reference_date) }}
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
                            @click="openCommunication()"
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
                        <span class="alert-content">El correo está en modo de vista previa. Puedes revisar los mensajes preparados antes de configurar el servicio de envío.</span>
                    </div>
                    <div class="tabs section-tabs" role="tablist" aria-label="Secciones de documentos">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="String(documentsTab === 'reports')"
                            :class="{ active: documentsTab === 'reports' }"
                            @click="documentsTab = 'reports'"
                            @keydown="handleTabKeydown"
                        >
                            Rendición de cuentas
                        </button>
                        <button
                            v-if="can('finance.view')"
                            type="button"
                            role="tab"
                            :aria-selected="String(documentsTab === 'charges')"
                            :class="{ active: documentsTab === 'charges' }"
                            @click="documentsTab = 'charges'"
                            @keydown="handleTabKeydown"
                        >
                            Avisos de cobro
                        </button>
                        <button
                            v-if="can('finance.view')"
                            type="button"
                            role="tab"
                            :aria-selected="String(documentsTab === 'statements')"
                            :class="{ active: documentsTab === 'statements' }"
                            @click="documentsTab = 'statements'"
                            @keydown="handleTabKeydown"
                        >
                            Estados de cuenta
                        </button>
                        <button
                            v-if="can('communications.manage')"
                            type="button"
                            role="tab"
                            :aria-selected="String(documentsTab === 'deliveries')"
                            :class="{ active: documentsTab === 'deliveries' }"
                            @click="documentsTab = 'deliveries'"
                            @keydown="handleTabKeydown"
                        >
                            Correos
                        </button>
                    </div>
                    <section class="panel">
                        <div v-if="documentsTab === 'reports'" class="community-reports">
                            <details v-for="period in workspace.periods.filter(period => period.status === 'issued')" :key="period.id" class="period-report">
                                <summary>
                                    <span>{{ displayMonth(period.month) }}</span>
                                    <strong>{{ formatMoney(period.total_usd_cents) }}</strong>
                                </summary>
                                <div class="report-totals">
                                    <span>Base distribuible <strong>{{ formatMoney(period.net_usd_cents) }}</strong></span>
                                    <span>Reserva del período <strong>{{ formatMoney(period.reserve_usd_cents) }}</strong></span>
                                    <span>Cuota por TH <strong>{{ formatMoney(period.unit_charge_usd_cents) }}</strong></span>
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
                                                <td class="numeric">{{ formatMoney(item.amount_usd_cents) }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                            <p v-if="!workspace.periods.some(period => period.status === 'issued')" class="empty-cell">El detalle de los gastos estará disponible al emitir cada período.</p>
                        </div>
                        <template v-if="documentsTab === 'charges'">
                            <div class="panel-heading">
                                <h2>Avisos de cobro emitidos</h2>
                                <span v-if="workspace.charges.length" class="filter-meta">
                                    {{ filteredCharges.length }} de {{ workspace.charges.length }}
                                </span>
                            </div>
                            <div v-if="workspace.charges.length" class="table-filters">
                                <div class="search-input">
                                    <Search :size="16" aria-hidden="true" />
                                    <input v-model="chargeFilters.search" type="search" placeholder="Buscar TH o concepto…" aria-label="Buscar aviso de cobro" />
                                </div>
                                <select v-model="chargeFilters.periodId" aria-label="Filtrar por período">
                                    <option value="">Todos los períodos</option>
                                    <option v-for="period in workspace.periods.filter(p => p.status === 'issued')" :key="period.id" :value="period.id">{{ displayMonth(period.month) }}</option>
                                </select>
                                <button
                                    v-if="chargeFilters.search || chargeFilters.periodId"
                                    type="button"
                                    class="button secondary small-button"
                                    @click="Object.assign(chargeFilters, { search: '', periodId: '' })"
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
                                        <tr v-for="charge in paginatedCharges" :key="charge.id">
                                            <td>
                                                <strong>
                                                    {{ propertyCode(charge.property_id) }}
                                                </strong>
                                            </td>
                                            <td>
                                                {{ displayMonth(charge.period?.month ?? workspace.periods.find(period => period.id === charge.financial_period_id)?.month) }}
                                            </td>
                                            <td>
                                                {{ charge.description ?? 'Cuota del condominio' }}
                                            </td>
                                            <td class="numeric">
                                                {{ formatMoney(chargeTotal(charge)) }}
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
                                        <tr v-if="!filteredCharges.length">
                                            <td colspan="5" class="empty-cell">
                                                {{ workspace.charges.length ? 'No hay avisos que coincidan con los filtros.' : 'Los avisos estarán disponibles al emitir un período.' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-if="filteredCharges.length > CHARGES_PAGE_SIZE" class="table-pagination">
                                <span class="pagination-info">Página {{ chargesPage }} de {{ chargesTotalPages }} · {{ filteredCharges.length }} avisos</span>
                                <div class="button-row">
                                    <button type="button" class="button secondary small-button" :disabled="chargesPage <= 1" @click="chargesPage--">Anterior</button>
                                    <button type="button" class="button secondary small-button" :disabled="chargesPage >= chargesTotalPages" @click="chargesPage++">Siguiente</button>
                                </div>
                            </div>
                        </template>
                        <div v-if="documentsTab === 'statements'" class="table-scroll">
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
                                            {{ occupantsFor(property.id, 'owner') }}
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
                        <template v-if="documentsTab === 'deliveries'">
                            <div class="panel-heading">
                                <h2>Historial de correos</h2>
                                <span v-if="workspace.deliveries.length" class="filter-meta">
                                    {{ filteredDeliveries.length }} de {{ workspace.deliveries.length }}
                                </span>
                            </div>
                            <div v-if="workspace.deliveries.length" class="table-filters">
                                <div class="search-input">
                                    <Search :size="16" aria-hidden="true" />
                                    <input v-model="deliveryFilters.search" type="search" placeholder="Buscar asunto o destinatario…" aria-label="Buscar correo" />
                                </div>
                                <select v-model="deliveryFilters.status" aria-label="Filtrar correo por estado">
                                    <option value="all">Todos los estados</option>
                                    <option value="sent">Enviados</option>
                                    <option value="preview">Vista previa</option>
                                    <option value="pending">Pendientes</option>
                                    <option value="queued">En cola</option>
                                    <option value="failed">Fallidos</option>
                                </select>
                                <button
                                    v-if="deliveryFilters.search || deliveryFilters.status !== 'all'"
                                    type="button"
                                    class="button secondary small-button"
                                    @click="Object.assign(deliveryFilters, { search: '', status: 'all' })"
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
                                        <tr v-for="delivery in paginatedDeliveries" :key="delivery.id">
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
                                                {{ displayDate(delivery.created_at) }}
                                            </td>
                                            <td>
                                                <div class="row-actions">
                                                    <button
                                                        v-if="['preview', 'failed'].includes(delivery.status) && !['log', 'array'].includes(workspace.mail_mode)"
                                                        type="button"
                                                        class="text-button"
                                                        :disabled="busy || confirming"
                                                        @click="requestConfirm({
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
                                        <tr v-if="!filteredDeliveries.length">
                                            <td colspan="5" class="empty-cell">
                                                {{ workspace.deliveries.length ? 'No hay correos que coincidan con los filtros.' : 'Los correos preparados aparecerán aquí con su estado.' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-if="filteredDeliveries.length > PAGE_SIZE" class="table-pagination">
                                <span class="pagination-info">Página {{ deliveriesPage }} de {{ deliveriesTotalPages }} · {{ filteredDeliveries.length }} mensajes</span>
                                <div class="button-row">
                                    <button type="button" class="button secondary small-button" :disabled="deliveriesPage <= 1" @click="deliveriesPage--">Anterior</button>
                                    <button type="button" class="button secondary small-button" :disabled="deliveriesPage >= deliveriesTotalPages" @click="deliveriesPage++">Siguiente</button>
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
                        <button type="button" class="button primary" @click="openUser()">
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
                                                    @click="openUser(account)"
                                                >
                                                    <Pencil :size="16" aria-hidden="true" />
                                                </button>
                                                <button
                                                    v-if="account.activation_pending && account.active"
                                                    type="button"
                                                    class="button secondary small-button"
                                                    @click="openDialog('reinvite', 'Renovar invitación', `/api/users/${account.id}/invite`, { name: account.name }, { submitLabel: 'Enviar invitación' })"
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
                    Terrazas del Atlántico · Sector C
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
        @submit="saveDialog"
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
            <label>
                Inmueble
                <select v-model="form.property_id" required>
                    <option disabled value="">
                        Seleccionar inmueble
                    </option>
                    <option v-for="property in workspace.properties" :key="property.id" :value="property.id">
                        {{ property.code }}
                    </option>
                </select>
            </label>
            <label>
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
                    <input v-model="form.paid_on" type="date" required :max="localDate()" :aria-invalid="fieldError('paid_on') ? 'true' : undefined" />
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
                    <button type="button" class="button secondary" :aria-busy="loadingRate || undefined" :disabled="loadingRate" @click="fetchRate">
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
                    {{ formatMoney(rateEquivalentCents) }}
                </strong>
            </div>
            <p v-if="form.rate_source && form.rate" class="form-help rate-reference">
                {{ form.rate_source }} · Referencia del {{ displayDate(form.rate_reference_date) }}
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
                        <select v-model="split.property_id" required>
                            <option disabled value="">
                                Seleccionar TH
                            </option>
                            <option
                                v-for="property in workspace.properties"
                                :key="property.id"
                                :value="property.id"
                            >
                                {{ property.code }}
                            </option>
                        </select>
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
                    {{ formatMoney(splitCents) }}
                    de
                    {{ formatMoney(rateEquivalentCents) }}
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
                <input v-model="form.date" type="date" :max="localDate()" required :aria-invalid="fieldError('date') ? 'true' : undefined" />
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
                <input v-model="form.condominium_name" required maxlength="150" />
            </label>
            <label>
                RIF
                <input v-model="form.rif" maxlength="30" />
            </label>
            <label>
                Correo de contacto
                <input v-model="form.contact_email" type="email" />
            </label>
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
            <button type="button" class="text-button" @click="openAudit">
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
                            {{ displayDate(entry.created_at) }}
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
                <select v-model="form.period_id" required>
                    <option disabled value="">
                        Seleccionar período
                    </option>
                    <option
                        v-for="period in workspace.periods.filter(period => period.status === 'issued')"
                        :key="period.id"
                        :value="period.id"
                    >
                        {{ displayMonth(period.month) }}
                    </option>
                </select>
            </label>
            <label class="full-width">
                Asunto
                <input v-model="form.subject" required maxlength="255" />
            </label>
            <label class="full-width">
                Mensaje
                <textarea v-model="form.body" required rows="5">
                </textarea>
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
                    <button type="button" class="button secondary" @click="copyInvitationUrl">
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
                    <option v-if="user.manages_administrators || form.role === 'admin'" value="admin">
                        Administrador
                    </option>
                </select>
            </label>
            <label class="checkbox-label full-width">
                <input v-model="form.active" type="checkbox" />
                Cuenta habilitada
            </label>
            <p v-if="dialog.method === 'POST'" class="form-help full-width">{{ form.role === 'resident' ? 'El residente indicará su correo al abrir la invitación de su TH.' : 'La persona recibirá por correo un enlace para elegir su contraseña.' }}</p>
            <label v-if="form.role === 'admin' && user.manages_administrators" class="checkbox-label full-width">
                <input v-model="form.manages_administrators" type="checkbox" /> Puede gestionar otras cuentas de administrador
            </label>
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
                        {{ formatMoney(statement.debt_usd_cents) }}
                    </strong>
                </div>
                <div>
                    <span>
                        Saldo a favor
                    </span>
                    <strong class="tabular" :class="statement.credit_usd_cents > 0 ? 'amount-credit' : 'amount-settled'">
                        {{ formatMoney(statement.credit_usd_cents) }}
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
                                {{ displayDate(charge.charged_on) }}
                            </td>
                            <td class="numeric">
                                {{ formatMoney(chargeTotal(charge)) }}
                            </td>
                            <td class="numeric">
                                {{ formatMoney(charge.outstanding_usd_cents) }}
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
                            <td>{{ displayDate(credit.credited_on) }}</td>
                            <td class="numeric">{{ formatMoney(credit.amount_usd_cents) }}</td>
                            <td class="numeric">{{ formatMoney(credit.available_usd_cents) }}</td>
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
        @submit="executeConfirm"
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
