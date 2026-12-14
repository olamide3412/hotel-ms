<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { formatNaira } from '@/Utils/naira';
import { formatDate } from '@/Utils/date';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';

const props = defineProps({
    invoice: { type: Object, required: true },
});

const { hasFeature } = useHotelFeatures();

const printInvoice = () => {
    window.print();
};
</script>

<template>
    <Head :title="`Invoice #${invoice.invoice_number}`" />

    <div class="min-h-screen bg-slate-100 dark:bg-slate-950 py-8 px-4 sm:px-6 lg:px-8 text-slate-800 dark:text-slate-200">
        <!-- Top Action Bar (Hidden on Print) -->
        <div class="max-w-4xl mx-auto mb-6 flex items-center justify-between print:hidden">
            <Link
                :href="route('billing.folios.show', invoice.folio_id)"
                class="inline-flex items-center text-xs font-semibold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white"
            >
                <i class="fa-solid fa-arrow-left mr-2"></i> Back to Folio Ledger
            </Link>

            <div class="flex items-center gap-3">
                <a
                    v-if="hasFeature('pdf_excel_exports')"
                    :href="route('billing.invoices.pdf', invoice.id)"
                    class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-2"
                >
                    <i class="fa-solid fa-file-pdf"></i>
                    <span>Download PDF</span>
                </a>
                <button
                    @click="printInvoice"
                    class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-2"
                >
                    <i class="fa-solid fa-print"></i>
                    <span>Print Invoice / Receipt</span>
                </button>
            </div>
        </div>

        <!-- Printable Invoice Container -->
        <div class="max-w-4xl mx-auto bg-white dark:bg-slate-900 rounded-2xl shadow-xl p-8 sm:p-12 border border-slate-200 dark:border-slate-800 print:shadow-none print:border-none print:p-0 print:m-0 print:max-w-full">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start gap-6 pb-8 border-b-2 border-slate-100 dark:border-slate-800">
                <div>
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-xl bg-amber-500 text-slate-950 flex items-center justify-center font-black text-xl shadow-md">
                            <i class="fa-solid fa-hotel"></i>
                        </div>
                        <div>
                            <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">
                                {{ invoice.hotel?.name || 'Hotel MS' }}
                            </h1>
                            <p class="text-xs text-slate-500 font-medium">Hospitality & Luxury Suites</p>
                        </div>
                    </div>

                    <div class="mt-4 text-xs text-slate-500 dark:text-slate-400 space-y-1">
                        <p v-if="invoice.hotel?.address">{{ invoice.hotel.address }}</p>
                        <p>
                            <span v-if="invoice.hotel?.phone">Tel: {{ invoice.hotel.phone }}</span>
                            <span v-if="invoice.hotel?.email" class="ml-3">Email: {{ invoice.hotel.email }}</span>
                        </p>
                        <p v-if="invoice.hotel?.tax_id" class="font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                            TIN / Tax ID: {{ invoice.hotel.tax_id }}
                        </p>
                    </div>
                </div>

                <!-- Invoice Meta Badge -->
                <div class="text-left sm:text-right">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold uppercase tracking-widest mb-2"
                        :class="Number(invoice.balance) <= 0 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300'"
                    >
                        {{ Number(invoice.balance) <= 0 ? 'Official Receipt (Paid)' : 'Tax Invoice (Unpaid)' }}
                    </span>
                    <h2 class="text-xl font-mono font-bold text-slate-900 dark:text-white">
                        #{{ invoice.invoice_number }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Date: {{ new Date(invoice.issued_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }) }}
                    </p>
                    <p class="text-xs text-slate-500">
                        Cashier: {{ invoice.issued_by?.name || 'Reception Staff' }}
                    </p>
                </div>
            </div>

            <!-- Billed Guest Details -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 py-6 border-b border-slate-100 dark:border-slate-800 text-xs">
                <div>
                    <h3 class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Guest / Billed To:</h3>
                    <p class="text-base font-bold text-slate-900 dark:text-white">
                        {{ invoice.folio?.guest?.first_name }} {{ invoice.folio?.guest?.last_name }}
                    </p>
                    <p class="text-slate-500 mt-1">{{ invoice.folio?.guest?.phone }}</p>
                    <p v-if="invoice.folio?.guest?.email" class="text-slate-500">{{ invoice.folio.guest.email }}</p>
                    <p v-if="invoice.folio?.guest?.address" class="text-slate-500">{{ invoice.folio.guest.address }}</p>
                </div>

                <div class="sm:text-right">
                    <h3 class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Stay Details:</h3>
                    <p v-if="invoice.folio?.reservation?.room" class="font-bold text-slate-900 dark:text-white">
                        Room {{ invoice.folio.reservation.room.room_number }} ({{ invoice.folio.reservation.room_type?.name }})
                    </p>
                    <p v-if="invoice.folio?.reservation" class="text-slate-500 mt-1">
                        Arrival: {{ formatDate(invoice.folio.reservation.arrival_date) }}
                        <span class="mx-1.5">•</span>
                        Departure: {{ formatDate(invoice.folio.reservation.departure_date) }}
                    </p>
                    <p class="text-slate-500 mt-1 font-mono">
                        Folio Reference: #{{ invoice.folio?.folio_number }}
                    </p>
                </div>
            </div>

            <!-- Itemized Charges Table -->
            <div class="py-6">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b-2 border-slate-200 dark:border-slate-800 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                            <th class="py-3 px-2">#</th>
                            <th class="py-3 px-2">Description</th>
                            <th class="py-3 px-2 text-center">Qty</th>
                            <th class="py-3 px-2 text-right">Unit Price</th>
                            <th class="py-3 px-2 text-right">Amount (₦)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        <tr v-for="(item, idx) in invoice.folio?.active_items" :key="item.id">
                            <td class="py-3 px-2 text-slate-400 font-mono text-[11px]">{{ idx + 1 }}</td>
                            <td class="py-3 px-2 font-medium text-slate-900 dark:text-white">
                                {{ item.description }}
                            </td>
                            <td class="py-3 px-2 text-center font-mono">{{ item.quantity }}</td>
                            <td class="py-3 px-2 text-right font-mono text-slate-600 dark:text-slate-300">
                                {{ formatNaira(item.unit_price) }}
                            </td>
                            <td class="py-3 px-2 text-right font-mono font-bold text-slate-900 dark:text-white">
                                {{ formatNaira(item.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Tax Summary & Totals -->
            <div class="flex justify-end pt-4 border-t-2 border-slate-200 dark:border-slate-800">
                <div class="w-full sm:w-80 space-y-2 text-xs">
                    <div class="flex justify-between text-slate-600 dark:text-slate-400">
                        <span>Subtotal (Net of Taxes):</span>
                        <span class="font-mono font-semibold">{{ formatNaira(invoice.subtotal) }}</span>
                    </div>
                    <div v-if="Number(invoice.service_charge) > 0" class="flex justify-between text-slate-600 dark:text-slate-400">
                        <span>Service Charge (10%):</span>
                        <span class="font-mono font-semibold">{{ formatNaira(invoice.service_charge) }}</span>
                    </div>
                    <div v-if="Number(invoice.vat) > 0" class="flex justify-between text-slate-600 dark:text-slate-400">
                        <span>Value Added Tax (VAT 7.5%):</span>
                        <span class="font-mono font-semibold">{{ formatNaira(invoice.vat) }}</span>
                    </div>
                    <div v-if="Number(invoice.consumption_tax) > 0" class="flex justify-between text-slate-600 dark:text-slate-400">
                        <span>State Consumption Tax (5%):</span>
                        <span class="font-mono font-semibold">{{ formatNaira(invoice.consumption_tax) }}</span>
                    </div>

                    <div class="pt-3 border-t border-slate-200 dark:border-slate-700 flex justify-between text-base font-black text-slate-900 dark:text-white">
                        <span>Total Payable:</span>
                        <span class="font-mono">{{ formatNaira(invoice.total) }}</span>
                    </div>

                    <div class="flex justify-between text-xs font-bold text-emerald-600 dark:text-emerald-400 pt-1">
                        <span>Total Paid / Credited:</span>
                        <span class="font-mono">{{ formatNaira(invoice.total_paid) }}</span>
                    </div>

                    <div class="pt-2 border-t border-slate-200 dark:border-slate-700 flex justify-between text-sm font-bold"
                        :class="Number(invoice.balance) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white'"
                    >
                        <span>Balance Due:</span>
                        <span class="font-mono">{{ formatNaira(invoice.balance) }}</span>
                    </div>
                </div>
            </div>

            <!-- Payment Breakdown Details -->
            <div v-if="invoice.folio?.payments && invoice.folio.payments.length > 0" class="mt-8 pt-6 border-t border-slate-100 dark:border-slate-800 text-xs">
                <h4 class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-3">Settlement Receipts:</h4>
                <div class="space-y-1.5 font-mono text-[11px] text-slate-600 dark:text-slate-300">
                    <div v-for="pmt in invoice.folio.payments" :key="pmt.id" class="flex justify-between items-center py-1 bg-slate-50 dark:bg-slate-800/40 px-3 rounded-lg">
                        <span>
                            <strong class="text-amber-600 dark:text-amber-400">#{{ pmt.payment_number }}</strong>
                            — {{ pmt.method }}
                            <span v-if="pmt.reference" class="text-slate-400"> (Ref: {{ pmt.reference }})</span>
                        </span>
                        <span class="font-bold text-emerald-600 dark:text-emerald-400">
                            {{ formatNaira(pmt.amount) }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Footer Legal & Sign-off -->
            <div class="mt-12 pt-6 border-t border-slate-100 dark:border-slate-800 text-center text-[10px] text-slate-400 space-y-1">
                <p class="font-semibold text-slate-600 dark:text-slate-300">Thank you for choosing {{ invoice.hotel?.name || 'us' }}!</p>
                <p>All hospitality transactions are subject to Nigerian tax laws and state hotel occupancy regulations.</p>
                <p>This document is an authentic computerized invoice/receipt generated by Hotel MS.</p>
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    body {
        background-color: #fff !important;
        color: #000 !important;
    }
}
</style>
