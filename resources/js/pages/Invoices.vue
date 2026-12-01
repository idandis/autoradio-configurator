<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    invoices: {
        data: Array<{ id: number; number: string; client_name: string; issued_on: string; order_reference: string | null; total_cents: number }>;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const euros = new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' });
const deleting = ref<number | null>(null);
const remove = (invoice: { id: number; number: string }) => {
    if (!window.confirm(`Eliminare definitivamente la fattura ${invoice.number} dal database?`)) return;
    deleting.value = invoice.id;
    router.delete(`/customers/invoices/${invoice.id}`, {
        preserveScroll: true,
        onFinish: () => { deleting.value = null; },
    });
};
</script>

<template>
    <Head title="Fatture" />
    <section class="grid gap-4 p-4">
        <div class="flex items-center gap-4">
            <Link href="/customers" class="text-sm underline">Clienti</Link>
            <h1 class="text-xl font-semibold">Fatture</h1>
        </div>
        <div class="overflow-x-auto rounded-lg border border-sidebar-border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-sidebar-border">
                    <tr>
                        <th class="p-3">Numero</th>
                        <th class="p-3">Data</th>
                        <th class="p-3">Cliente</th>
                        <th class="p-3">Ordine</th>
                        <th class="p-3 text-right">Totale</th>
                        <th class="p-3 text-right">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="invoice in invoices.data" :key="invoice.id" class="border-b border-sidebar-border last:border-0">
                        <td class="whitespace-nowrap p-3"><a :href="`/customers/invoices/${invoice.id}`" target="_blank" rel="noopener" class="underline">{{ invoice.number }}</a></td>
                        <td class="whitespace-nowrap p-3">{{ invoice.issued_on.split('-').reverse().join('/') }}</td>
                        <td class="p-3">{{ invoice.client_name }}</td>
                        <td class="p-3">{{ invoice.order_reference || '—' }}</td>
                        <td class="whitespace-nowrap p-3 text-right">{{ euros.format(invoice.total_cents / 100) }}</td>
                        <td class="whitespace-nowrap p-3 text-right">
                            <Link :href="`/customers/invoices/${invoice.id}/edit`" class="mr-2 inline-flex rounded border border-sidebar-border px-3 py-1 hover:bg-accent">Modifica PDF</Link>
                            <button type="button" :disabled="deleting !== null" class="rounded border border-red-600 px-3 py-1 text-red-500 disabled:opacity-50" @click="remove(invoice)">Elimina</button>
                        </td>
                    </tr>
                    <tr v-if="!invoices.data.length"><td colspan="6" class="p-3">Nessuna fattura</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="invoices.prev_page_url || invoices.next_page_url" class="flex gap-4 text-sm" aria-label="Pagine fatture">
            <Link v-if="invoices.prev_page_url" :href="invoices.prev_page_url" class="underline">Precedente</Link>
            <Link v-if="invoices.next_page_url" :href="invoices.next_page_url" class="underline">Successiva</Link>
        </nav>
    </section>
</template>
