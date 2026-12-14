<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';
import { usePermissions } from '@/Composables/usePermissions';
import { useToast } from 'vue-toastification';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    folio: { type: Object, required: true },
    metrics: { type: Object, required: true },
    paymentMethods: { type: Array, required: true },
    chargeSources: { type: Array, required: true },
});

const toast = useToast();
const page = usePage();
const { hasFeature } = useHotelFeatures();
const { can } = usePermissions();
const gatewayLoading = ref(null);
const isCancelledReservation = computed(() => props.folio.reservation?.status === 'cancelled');
const canMutateBilling = computed(() => props.folio.status === 'open' && !isCancelledReservation.value);
const canVoidCharges = computed(() => canMutateBilling.value && can('folio.void_charges'));
const canIssueDiscountOrRefund = computed(() => {
    const user = page.props.auth?.user;
    if (!user) return false;
    if (user.is_super_admin) return true;
    const role = String(user.role || '').toLowerCase();
    return ['super administrator', 'hotel manager', 'accountant'].includes(role);
});

const startOnlinePayment = async (gateway) => {
    const amountNaira = Number(props.metrics.balance || 0);
    if (!amountNaira || amountNaira <= 0) {
        toast.info('No outstanding balance to collect online.');
        return;
    }
    gatewayLoading.value = gateway;
    try {
        const routeName = gateway === 'paystack' ? 'billing.folios.paystack.init' : 'billing.folios.flutterwave.init';
        const { data } = await axios.post(route(routeName, props.folio.id), {
            amount: amountNaira,
            email: props.folio.guest?.email || undefined,
        });
        if (data.authorization_url) {
            window.open(data.authorization_url, '_blank', 'noopener');
            toast.success(`Checkout initialized (Ref: ${data.reference}).`);
        }
    } catch (err) {
        toast.error(err.response?.data?.message || err.response?.data?.error || `Failed to initialize ${gateway}.`);
    } finally {
        gatewayLoading.value = null;
    }
};

const applyQuickDiscount = () => {
    const amount = prompt('Enter discount amount in Naira (₦):');
    if (!amount || Number(amount) <= 0) return;
    const reason = prompt('Enter mandatory reason for discount:');
    if (!reason) return;
    useForm({ amount: Number(amount), reason }).post(route('billing.folios.discount', props.folio.id));
};

const issueQuickRefund = () => {
    const amount = prompt('Enter refund amount in Naira (₦):');
    if (!amount || Number(amount) <= 0) return;
    const reason = prompt('Enter mandatory reason for refund:');
    if (!reason) return;
    useForm({ amount: Number(amount), method: 'bank_transfer', reason }).post(route('billing.folios.refund', props.folio.id));
};

// Modals
const showChargeModal = ref(false);
const showPaymentModal = ref(false);
const showVoidModal = ref(false);
const selectedItemToVoid = ref(null);

// Forms
const chargeForm = useForm({
    description: '',
    source_type: 'misc',
    quantity: 1,
    unit_price: '',
    apply_taxes: false,
});

const paymentForm = useForm({
    method: 'cash',
    amount: '',
    bank_name: '',
    reference: '',
    notes: '',
});

const voidForm = useForm({
    reason: '',
});

const openVoidModal = (item) => {
    selectedItemToVoid.value = item;
    voidForm.reason = '';
    showVoidModal.value = true;
};

const submitCharge = () => {
    chargeForm.post(route('billing.folios.charges.store', props.folio.id), {
        onSuccess: () => {
            showChargeModal.value = false;
            chargeForm.reset();
        },
    });
};

const submitPayment = () => {
    paymentForm.post(route('billing.folios.payments.store', props.folio.id), {
        onSuccess: () => {
            showPaymentModal.value = false;
            paymentForm.reset();
        },
    });
};

const submitVoid = () => {
    if (!selectedItemToVoid.value) return;

    voidForm.post(route('billing.folios.items.void', [props.folio.id, selectedItemToVoid.value.id]), {
        onSuccess: () => {
            showVoidModal.value = false;
            selectedItemToVoid.value = null;
            voidForm.reset();
        },
    });
};

const generateInvoice = () => {
    useForm({}).post(route('billing.folios.invoice', props.folio.id));
};

const closeFolio = () => {
    if (!props.metrics.is_settled) {
        toast.error('Cannot close an unsettled folio with outstanding balance.');
        return;
    }

    if (confirm('Are you sure you want to close and finalize this folio?')) {
        useForm({}).post(route('billing.folios.close', props.folio.id));
    }
};

const activeTab = ref('items');
</script>

<template>
    <Head :title="`Folio #${folio.folio_number} - Billing`" />

    <div class="space-y-6">
        <!-- Top Bar Navigation & Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-6 rounded-2xl shadow-xs border border-slate-200 dark:border-slate-800">
            <div>
                <div class="flex items-center gap-3">
                    <Link
                        v-if="folio.reservation"
                        :href="route('frontdesk.reservations.show', folio.reservation.id)"
                        class="inline-flex items-center text-xs font-semibold text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 transition"
                    >
                        <i class="fa-solid fa-arrow-left mr-1.5"></i> Back to Reservation
                    </Link>
                    <span v-if="folio.reservation" class="text-slate-300 dark:text-slate-700">|</span>
                    <span
                        class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider"
                        :class="folio.status === 'open' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400 border border-slate-300 dark:border-slate-700'"
                    >
                        Folio {{ folio.status }}
                    </span>
                </div>
                <h1 class="text-2xl font-black text-slate-900 dark:text-white mt-1 flex items-center gap-3">
                    <span>Folio #{{ folio.folio_number }}</span>
                </h1>
                <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500 dark:text-slate-400 mt-2">
                    <span class="flex items-center">
                        <i class="fa-solid fa-user text-amber-500 mr-1.5"></i>
                        <strong>{{ folio.guest?.first_name }} {{ folio.guest?.last_name }}</strong>
                    </span>
                    <span class="flex items-center">
                        <i class="fa-solid fa-phone text-slate-400 mr-1.5"></i>
                        {{ folio.guest?.phone }}
                    </span>
                    <span v-if="folio.reservation?.room" class="flex items-center">
                        <i class="fa-solid fa-door-open text-blue-500 mr-1.5"></i>
                        Room {{ folio.reservation.room.room_number }} ({{ folio.reservation.room_type?.name }})
                    </span>
                    <span class="flex items-center">
                        <i class="fa-solid fa-calendar text-slate-400 mr-1.5"></i>
                        Opened: {{ new Date(folio.opened_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) }}
                    </span>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-wrap items-center gap-2">
                <span
                    v-if="isCancelledReservation"
                    class="px-3.5 py-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-extrabold flex items-center gap-1.5"
                >
                    <i class="fa-solid fa-ban"></i>
                    <span>Reservation Cancelled &mdash; Billing Locked</span>
                </span>
                <button
                    v-if="canMutateBilling"
                    @click="showChargeModal = true"
                    class="px-4 py-2.5 bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center"
                >
                    <i class="fa-solid fa-plus mr-1.5 text-amber-400"></i> Post Charge
                </button>
                <button
                    v-if="canMutateBilling"
                    @click="showPaymentModal = true"
                    class="px-4 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center"
                >
                    <i class="fa-solid fa-money-bill-wave mr-1.5"></i> Record Payment
                </button>
                <button
                    v-if="canMutateBilling && !metrics.is_settled && hasFeature('paystack')"
                    @click="startOnlinePayment('paystack')"
                    :disabled="gatewayLoading === 'paystack'"
                    class="px-4 py-2.5 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center disabled:opacity-50"
                >
                    <i class="fa-solid fa-credit-card mr-1.5"></i>
                    {{ gatewayLoading === 'paystack' ? 'Initializing...' : 'Pay via Paystack' }}
                </button>
                <button
                    v-if="canMutateBilling && !metrics.is_settled && hasFeature('flutterwave')"
                    @click="startOnlinePayment('flutterwave')"
                    :disabled="gatewayLoading === 'flutterwave'"
                    class="px-4 py-2.5 bg-orange-500 hover:bg-orange-400 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center disabled:opacity-50"
                >
                    <i class="fa-solid fa-bolt mr-1.5"></i>
                    {{ gatewayLoading === 'flutterwave' ? 'Initializing...' : 'Pay via Flutterwave' }}
                </button>
                <button
                    v-if="canMutateBilling && hasFeature('refunds_discounts') && canIssueDiscountOrRefund"
                    @click="applyQuickDiscount"
                    class="px-3.5 py-2.5 bg-purple-50 dark:bg-purple-950/50 hover:bg-purple-100 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800 rounded-xl text-xs font-bold shadow-sm transition flex items-center cursor-pointer"
                >
                    <i class="fa-solid fa-tag mr-1.5"></i> Discount
                </button>
                <button
                    v-if="hasFeature('refunds_discounts') && canIssueDiscountOrRefund && Number(metrics.total_payments) > 0"
                    @click="issueQuickRefund"
                    class="px-3.5 py-2.5 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 rounded-xl text-xs font-bold shadow-sm transition flex items-center cursor-pointer"
                >
                    <i class="fa-solid fa-rotate-left mr-1.5"></i> Refund
                </button>
                <button
                    @click="generateInvoice"
                    class="px-4 py-2.5 bg-indigo-50 dark:bg-indigo-950/50 hover:bg-indigo-100 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-xl text-xs font-bold shadow-sm transition flex items-center"
                >
                    <i class="fa-solid fa-file-invoice mr-1.5"></i> Generate Invoice
                </button>
                <button
                    v-if="canMutateBilling && metrics.is_settled"
                    @click="closeFolio"
                    class="px-4 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl text-xs font-bold shadow-sm transition flex items-center"
                >
                    <i class="fa-solid fa-lock mr-1.5"></i> Close Folio
                </button>
            </div>
        </div>

        <!-- Metric Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
            <!-- Total Charges -->
            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs">
                <div class="flex items-center justify-between text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">
                    <span>Total Charges</span>
                    <div class="w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-950/50 text-blue-600 flex items-center justify-center">
                        <i class="fa-solid fa-receipt"></i>
                    </div>
                </div>
                <div class="text-2xl font-black text-slate-900 dark:text-white">
                    {{ formatNaira(metrics.total_charges) }}
                </div>
                <div class="text-[11px] text-slate-400 mt-1">
                    Sum of active posted services & taxes
                </div>
            </div>

            <!-- Total Payments -->
            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs">
                <div class="flex items-center justify-between text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">
                    <span>Payments Received</span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 flex items-center justify-center">
                        <i class="fa-solid fa-check-double"></i>
                    </div>
                </div>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400">
                    {{ formatNaira(metrics.total_payments) }}
                </div>
                <div class="text-[11px] text-slate-400 mt-1">
                    Total cleared deposits & receipts
                </div>
            </div>

            <!-- Balance Due -->
            <div
                class="p-5 rounded-2xl border shadow-xs"
                :class="Number(metrics.balance) > 0 ? 'bg-rose-50/50 dark:bg-rose-950/20 border-rose-200 dark:border-rose-900/50' : 'bg-emerald-50/50 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-900/50'"
            >
                <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider mb-2" :class="Number(metrics.balance) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                    <span>Outstanding Balance</span>
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center" :class="Number(metrics.balance) > 0 ? 'bg-rose-100 dark:bg-rose-900/50 text-rose-600' : 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600'">
                        <i :class="Number(metrics.balance) > 0 ? 'fa-solid fa-hourglass-half' : 'fa-solid fa-circle-check'"></i>
                    </div>
                </div>
                <div class="text-2xl font-black" :class="Number(metrics.balance) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                    {{ formatNaira(metrics.balance) }}
                </div>
                <div class="text-[11px] font-medium mt-1" :class="Number(metrics.balance) > 0 ? 'text-rose-500' : 'text-emerald-600'">
                    {{ metrics.is_settled ? 'Account fully settled ✓' : 'Settlement required before checkout' }}
                </div>
            </div>
        </div>

        <!-- Ledger Tabs & Main Tables -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
            <!-- Tabs -->
            <div class="flex border-b border-slate-200 dark:border-slate-800 px-6 pt-4 gap-6">
                <button
                    @click="activeTab = 'items'"
                    class="pb-4 text-sm font-bold border-b-2 transition flex items-center gap-2"
                    :class="activeTab === 'items' ? 'border-amber-500 text-amber-600 dark:text-amber-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'"
                >
                    <i class="fa-solid fa-list-check"></i>
                    <span>Folio Charges ({{ folio.items?.length || 0 }})</span>
                </button>
                <button
                    @click="activeTab = 'payments'"
                    class="pb-4 text-sm font-bold border-b-2 transition flex items-center gap-2"
                    :class="activeTab === 'payments' ? 'border-amber-500 text-amber-600 dark:text-amber-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'"
                >
                    <i class="fa-solid fa-credit-card"></i>
                    <span>Payments Received ({{ folio.payments?.length || 0 }})</span>
                </button>
                <button
                    @click="activeTab = 'invoices'"
                    class="pb-4 text-sm font-bold border-b-2 transition flex items-center gap-2"
                    :class="activeTab === 'invoices' ? 'border-amber-500 text-amber-600 dark:text-amber-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'"
                >
                    <i class="fa-solid fa-file-invoice"></i>
                    <span>Invoices ({{ folio.invoices?.length || 0 }})</span>
                </button>
            </div>

            <!-- Tab 1: Line Items Ledger -->
            <div v-if="activeTab === 'items'" class="p-6">
                <div v-if="folio.items && folio.items.length > 0" class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-3">Date</th>
                                <th class="py-3 px-3">Category</th>
                                <th class="py-3 px-3">Description</th>
                                <th class="py-3 px-3 text-center">Qty</th>
                                <th class="py-3 px-3 text-right">Unit Price</th>
                                <th class="py-3 px-3 text-right">Total Amount</th>
                                <th class="py-3 px-3">Posted By</th>
                                <th class="py-3 px-3 text-center">Status</th>
                                <th class="py-3 px-3 text-right" v-if="canVoidCharges">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 text-xs">
                            <tr
                                v-for="item in folio.items"
                                :key="item.id"
                                :class="item.is_void ? 'opacity-40 line-through bg-slate-50/50 dark:bg-slate-950/40' : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/40'"
                            >
                                <td class="py-3 px-3 text-slate-500 whitespace-nowrap">
                                    {{ new Date(item.created_at).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) }}
                                </td>
                                <td class="py-3 px-3">
                                    <span
                                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide"
                                        :class="{
                                            'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300': item.source_type === 'room_charge',
                                            'bg-purple-50 text-purple-700 dark:bg-purple-950 dark:text-purple-300': item.source_type === 'pos',
                                            'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300': item.source_type === 'service_charge',
                                            'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300': item.source_type === 'tax',
                                            'bg-teal-50 text-teal-700 dark:bg-teal-950 dark:text-teal-300': item.source_type === 'laundry',
                                            'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300': item.source_type === 'misc',
                                        }"
                                    >
                                        {{ item.source_type }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 font-medium text-slate-900 dark:text-white">
                                    {{ item.description }}
                                </td>
                                <td class="py-3 px-3 text-center text-slate-600 dark:text-slate-300 font-mono">
                                    {{ item.quantity }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-slate-600 dark:text-slate-300">
                                    {{ formatNaira(item.unit_price) }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 dark:text-white">
                                    {{ formatNaira(item.amount) }}
                                </td>
                                <td class="py-3 px-3 text-slate-500 text-[11px]">
                                    {{ item.posted_by?.name || 'System' }}
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <span
                                        v-if="item.is_void"
                                        class="px-2 py-0.5 bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300 rounded text-[10px] font-bold"
                                        :title="`Void reason: ${item.void_reason}`"
                                    >
                                        VOID
                                    </span>
                                    <span v-else class="text-emerald-500 font-bold">✓</span>
                                </td>
                                <td class="py-3 px-3 text-right" v-if="canVoidCharges">
                                    <button
                                        v-if="!item.is_void"
                                        @click="openVoidModal(item)"
                                        class="text-rose-500 hover:text-rose-700 text-xs font-semibold transition"
                                        title="Void this charge"
                                    >
                                        Void
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="py-12 text-center text-slate-400">
                    <i class="fa-solid fa-receipt text-3xl mb-3 text-slate-300 dark:text-slate-700"></i>
                    <p class="text-sm font-medium">No charges posted to this folio yet.</p>
                </div>
            </div>

            <!-- Tab 2: Payments Received -->
            <div v-if="activeTab === 'payments'" class="p-6">
                <div v-if="folio.payments && folio.payments.length > 0" class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-3">Receipt / Payment #</th>
                                <th class="py-3 px-3">Date</th>
                                <th class="py-3 px-3">Payment Method</th>
                                <th class="py-3 px-3">Reference / Bank</th>
                                <th class="py-3 px-3 text-right">Amount Paid</th>
                                <th class="py-3 px-3">Cashier</th>
                                <th class="py-3 px-3">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 text-xs">
                            <tr v-for="payment in folio.payments" :key="payment.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="py-3 px-3 font-mono font-bold text-amber-600 dark:text-amber-400">
                                    {{ payment.payment_number }}
                                </td>
                                <td class="py-3 px-3 text-slate-500 whitespace-nowrap">
                                    {{ new Date(payment.received_at).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) }}
                                </td>
                                <td class="py-3 px-3">
                                    <span class="px-2 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 rounded text-[11px] font-semibold uppercase">
                                        <i class="fa-solid fa-wallet mr-1 text-slate-400"></i>
                                        {{ payment.method }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 font-mono text-slate-600 dark:text-slate-400">
                                    <span v-if="payment.bank_name" class="font-bold text-slate-700 dark:text-slate-300">{{ payment.bank_name }}: </span>
                                    {{ payment.reference || '—' }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                    {{ formatNaira(payment.amount) }}
                                </td>
                                <td class="py-3 px-3 text-slate-500">
                                    {{ payment.received_by?.name || 'Staff' }}
                                </td>
                                <td class="py-3 px-3 text-slate-400 italic">
                                    {{ payment.notes || '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="py-12 text-center text-slate-400">
                    <i class="fa-solid fa-wallet text-3xl mb-3 text-slate-300 dark:text-slate-700"></i>
                    <p class="text-sm font-medium">No payments recorded yet.</p>
                </div>
            </div>

            <!-- Tab 3: Invoices -->
            <div v-if="activeTab === 'invoices'" class="p-6">
                <div v-if="folio.invoices && folio.invoices.length > 0" class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-3">Invoice Number</th>
                                <th class="py-3 px-3">Issued Date</th>
                                <th class="py-3 px-3 text-right">Subtotal</th>
                                <th class="py-3 px-3 text-right">VAT</th>
                                <th class="py-3 px-3 text-right">Service Chg</th>
                                <th class="py-3 px-3 text-right">Total</th>
                                <th class="py-3 px-3 text-right">Balance</th>
                                <th class="py-3 px-3 text-center">Status</th>
                                <th class="py-3 px-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 text-xs">
                            <tr v-for="inv in folio.invoices" :key="inv.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="py-3 px-3 font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                    {{ inv.invoice_number }}
                                </td>
                                <td class="py-3 px-3 text-slate-500 whitespace-nowrap">
                                    {{ new Date(inv.issued_at).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-slate-600 dark:text-slate-300">
                                    {{ formatNaira(inv.subtotal) }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-slate-600 dark:text-slate-300">
                                    {{ formatNaira(inv.vat) }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-slate-600 dark:text-slate-300">
                                    {{ formatNaira(inv.service_charge) }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 dark:text-white">
                                    {{ formatNaira(inv.total) }}
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold" :class="Number(inv.balance) > 0 ? 'text-rose-500' : 'text-emerald-500'">
                                    {{ formatNaira(inv.balance) }}
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <span
                                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase"
                                        :class="inv.status === 'paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                                    >
                                        {{ inv.status }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-right">
                                    <Link
                                        :href="route('billing.invoices.show', inv.id)"
                                        class="inline-flex items-center text-xs font-bold text-indigo-600 hover:text-indigo-800"
                                    >
                                        <i class="fa-solid fa-print mr-1"></i> Print
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="py-12 text-center text-slate-400">
                    <i class="fa-solid fa-file-invoice text-3xl mb-3 text-slate-300 dark:text-slate-700"></i>
                    <p class="text-sm font-medium">No invoices issued for this folio yet.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: Post Charge -->
    <div v-if="showChargeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <i class="fa-solid fa-plus text-amber-500"></i>
                    <span>Post Charge to Folio</span>
                </h3>
                <button @click="showChargeModal = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="submitCharge" class="mt-4 space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Category / Source</label>
                    <select
                        v-model="chargeForm.source_type"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                    >
                        <option v-for="source in chargeSources" :key="source.value" :value="source.value">
                            {{ source.label }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Description</label>
                    <input
                        v-model="chargeForm.description"
                        type="text"
                        required
                        placeholder="e.g. Dry Cleaning - 2 Suits"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Quantity</label>
                        <input
                            v-model.number="chargeForm.quantity"
                            type="number"
                            min="1"
                            required
                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Unit Price (₦)</label>
                        <input
                            v-model="chargeForm.unit_price"
                            type="number"
                            step="0.01"
                            min="0"
                            required
                            placeholder="5000"
                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                        />
                    </div>
                </div>

                <div class="pt-2">
                    <label class="flex items-center space-x-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer">
                        <input
                            v-model="chargeForm.apply_taxes"
                            type="checkbox"
                            class="rounded border-slate-300 text-amber-500 focus:ring-amber-400 h-4 w-4"
                        />
                        <span>Apply Nigerian Taxes & Service Charge (VAT 7.5%, SC 10%, Consumption Tax 5%)</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        @click="showChargeModal = false"
                        class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="chargeForm.processing"
                        class="px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-bold rounded-xl shadow-sm transition"
                    >
                        Post Charge
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Record Payment -->
    <div v-if="showPaymentModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <i class="fa-solid fa-money-bill-wave text-emerald-500"></i>
                    <span>Record Payment</span>
                </h3>
                <button @click="showPaymentModal = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="submitPayment" class="mt-4 space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Payment Method</label>
                    <select
                        v-model="paymentForm.method"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                    >
                        <option v-for="method in paymentMethods" :key="method.value" :value="method.value">
                            {{ method.label }}
                        </option>
                    </select>
                </div>

                <div>
                    <div class="flex justify-between items-center mb-1">
                        <label class="block text-xs font-semibold uppercase text-slate-500">Amount to Pay (₦)</label>
                        <button
                            type="button"
                            @click="paymentForm.amount = Number(metrics.balance || 0).toFixed(2)"
                            class="text-[11px] font-bold text-emerald-600 hover:underline"
                        >
                            Full Balance ({{ formatNaira(metrics.balance) }})
                        </button>
                    </div>
                    <input
                        v-model="paymentForm.amount"
                        type="number"
                        step="0.01"
                        min="1"
                        required
                        placeholder="50000"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm font-mono font-bold"
                    />
                </div>

                <div v-if="paymentForm.method === 'bank_transfer'">
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Receiving Bank</label>
                    <input
                        v-model="paymentForm.bank_name"
                        type="text"
                        placeholder="e.g. Zenith Bank / GTBank"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                    />
                </div>

                <div v-if="['bank_transfer', 'card_terminal'].includes(paymentForm.method)">
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">
                        {{ paymentForm.method === 'card_terminal' ? 'POS Slip STAN / RRN' : 'Bank Transfer Reference / Session ID' }}
                    </label>
                    <input
                        v-model="paymentForm.reference"
                        type="text"
                        placeholder="e.g. 00092837482"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm font-mono"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Payment Notes (Optional)</label>
                    <input
                        v-model="paymentForm.notes"
                        type="text"
                        placeholder="e.g. Guest settlement at reception desk"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                    />
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        @click="showPaymentModal = false"
                        class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="paymentForm.processing"
                        class="px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 text-white text-xs font-bold rounded-xl shadow-sm transition"
                    >
                        Confirm Payment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Void Item -->
    <div v-if="showVoidModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-lg font-bold text-rose-600 flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>Void Folio Charge</span>
                </h3>
                <button @click="showVoidModal = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="submitVoid" class="mt-4 space-y-4">
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    You are voiding: <strong>{{ selectedItemToVoid?.description }}</strong> ({{ formatNaira(selectedItemToVoid?.amount) }}).
                    Any automatic taxes attached to this line item will also be reversed.
                </p>

                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-500 mb-1">Reason for Void *</label>
                    <textarea
                        v-model="voidForm.reason"
                        required
                        rows="3"
                        placeholder="e.g. Posted in error by front desk / guest did not utilize service"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm"
                    ></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        @click="showVoidModal = false"
                        class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="voidForm.processing"
                        class="px-5 py-2.5 bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold rounded-xl shadow-sm transition"
                    >
                        Confirm Void
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
