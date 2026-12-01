<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Item = { code: string; description: string; quantity: number; unit_cents: number };
type Details = {
    operation_date?: string | null; quote?: string | null; phone?: string | null; email?: string | null;
    tax_id?: string; address?: string; postal_code?: string; city?: string; province?: string;
    country?: string; destination?: 'canarias' | 'outside'; tax?: 'IGIC' | 'IVA';
    rate?: number; tax_note?: string | null; vehicle?: string | null; vehicle_image?: string | null;
    shipping_cents?: number; items?: Item[];
};
type Invoice = { id: number; number: string; issued_on: string; client_name: string; order_reference: string | null; details: Details };

const props = defineProps<{ invoice: Invoice }>();
const d = props.invoice.details ?? {};
const form = useForm({
    issued_on: props.invoice.issued_on,
    client_name: props.invoice.client_name,
    order_reference: props.invoice.order_reference ?? '',
    details: {
        operation_date: d.operation_date ?? '', quote: d.quote ?? '', phone: d.phone ?? '', email: d.email ?? '',
        tax_id: d.tax_id ?? '', address: d.address ?? '', postal_code: d.postal_code ?? '',
        city: d.city ?? '', province: d.province ?? '', country: d.country ?? '',
        destination: d.destination ?? 'canarias', tax: d.tax ?? 'IGIC', rate: d.rate ?? 0,
        tax_note: d.tax_note ?? '', vehicle: d.vehicle ?? '', vehicle_image: d.vehicle_image ?? '',
        shipping_cents: d.shipping_cents ?? 0,
        items: (d.items ?? []).map(item => ({
            code: item.code ?? '', description: item.description, quantity: item.quantity, unit_cents: item.unit_cents,
        })),
    },
});

const saved = ref(false);
const euros = new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' });
const total = computed(() => form.details.items.reduce((sum, item) => sum + Number(item.quantity || 0) * Number(item.unit_cents || 0), 0));
const field = 'w-full rounded border border-sidebar-border bg-background px-3 py-2 text-sm';

function addItem() {
    form.details.items.push({ code: '', description: '', quantity: 1, unit_cents: 0 });
}

function setUnitPrice(item: Item, event: Event) {
    const input = event.target as HTMLInputElement;
    const amount = Number(input.value.replace(',', '.'));
    if (Number.isFinite(amount)) item.unit_cents = Math.round(amount * 100);
    input.value = (item.unit_cents / 100).toFixed(2);
}

function save() {
    form.put(`/customers/invoices/${props.invoice.id}`, { preserveScroll: true, onSuccess: () => { saved.value = true; } });
}
</script>

<template>
    <Head :title="`Modifica fattura ${invoice.number}`" />
    <section class="mx-auto grid max-w-5xl gap-5 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <Link href="/customers/invoices" class="text-sm underline">← Fatture</Link>
                <h1 class="mt-2 text-xl font-semibold">Modifica PDF · {{ invoice.number }}</h1>
            </div>
            <a :href="`/customers/invoices/${invoice.id}`" target="_blank" rel="noopener" class="rounded border border-sidebar-border px-4 py-2 text-sm hover:bg-accent">Apri PDF salvato ↗</a>
        </div>
        <p class="text-sm text-muted-foreground">Modifica i dati e salva. Il numero della fattura resta invariato; il PDF viene aggiornato con i nuovi dati.</p>
        <p v-if="saved" role="status" class="rounded border border-emerald-700 bg-emerald-950/30 p-3 text-sm text-emerald-400">Fattura salvata. Puoi aprire il PDF aggiornato.</p>
        <div v-if="Object.keys(form.errors).length" role="alert" class="rounded border border-red-700 bg-red-950/30 p-3 text-sm text-red-300">
            <p v-for="(message, key) in form.errors" :key="key">{{ message }}</p>
        </div>
        <form class="grid gap-5" @submit.prevent="save" @input="saved = false" @change="saved = false">
            <fieldset class="grid gap-3 rounded-lg border border-sidebar-border p-4 md:grid-cols-2">
                <legend class="px-1 font-semibold">Fattura e cliente</legend>
                <label class="grid gap-1 text-sm">Data fattura<input v-model="form.issued_on" type="date" required :class="field" /></label>
                <label class="grid gap-1 text-sm">Data operazione<input v-model="form.details.operation_date" type="date" :class="field" /></label>
                <label class="grid gap-1 text-sm">Cliente / ragione sociale<input v-model="form.client_name" required maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">NIF / CIF<input v-model="form.details.tax_id" required maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Ordine<input v-model="form.order_reference" maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Preventivo<input v-model="form.details.quote" maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Telefono<input v-model="form.details.phone" maxlength="100" :class="field" /></label>
                <label class="grid gap-1 text-sm">Email<input v-model="form.details.email" type="email" maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm md:col-span-2">Indirizzo<input v-model="form.details.address" required maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Codice postale<input v-model="form.details.postal_code" required maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Città<input v-model="form.details.city" required maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Provincia / isola<input v-model="form.details.province" required maxlength="150" :class="field" /></label>
                <label class="grid gap-1 text-sm">Paese<input v-model="form.details.country" required maxlength="150" :class="field" /></label>
            </fieldset>

            <fieldset class="grid gap-3 rounded-lg border border-sidebar-border p-4 md:grid-cols-2">
                <legend class="px-1 font-semibold">Veicolo e imposte</legend>
                <label class="grid gap-1 text-sm">Veicolo<input v-model="form.details.vehicle" maxlength="255" :class="field" /></label>
                <label class="grid gap-1 text-sm">Immagine veicolo (percorso locale)<input v-model="form.details.vehicle_image" placeholder="/storage/..." maxlength="2048" :class="field" /></label>
                <label class="grid gap-1 text-sm">Destinazione<select v-model="form.details.destination" :class="field"><option value="canarias">Canarie</option><option value="outside">Fuori Canarie</option></select></label>
                <label class="grid gap-1 text-sm">Imposta<select v-model="form.details.tax" :class="field"><option value="IGIC">IGIC</option><option value="IVA">IVA</option></select></label>
                <label class="grid gap-1 text-sm">Aliquota %<input v-model.number="form.details.rate" type="number" min="0" max="100" step="0.01" required :class="field" /></label>
                <label class="grid gap-1 text-sm md:col-span-2">Nota imposte<textarea v-model="form.details.tax_note" rows="2" maxlength="500" :class="field" /></label>
            </fieldset>

            <fieldset class="grid gap-3 rounded-lg border border-sidebar-border p-4">
                <legend class="px-1 font-semibold">Righe fattura</legend>
                <div v-for="(item, index) in form.details.items" :key="index" class="grid gap-2 rounded border border-sidebar-border p-3 md:grid-cols-[1fr_2fr_6rem_8rem_auto] md:items-end">
                    <label class="grid gap-1 text-sm">Codice<input v-model="item.code" maxlength="255" :class="field" /></label>
                    <label class="grid gap-1 text-sm">Descrizione<input v-model="item.description" required maxlength="2000" :class="field" /></label>
                    <label class="grid gap-1 text-sm">Quantità<input v-model.number="item.quantity" type="number" min="1" max="9999" required :class="field" /></label>
                    <label class="grid gap-1 text-sm">Prezzo unitario €<input type="number" step="0.01" :value="(item.unit_cents / 100).toFixed(2)" required :class="field" @change="setUnitPrice(item, $event)" /></label>
                    <button type="button" class="rounded border border-red-700 px-3 py-2 text-sm text-red-400" @click="form.details.items.splice(index, 1)">Rimuovi</button>
                </div>
                <button type="button" class="w-fit rounded border border-sidebar-border px-3 py-2 text-sm hover:bg-accent" @click="addItem">+ Aggiungi riga</button>
                <p class="text-right font-semibold">Totale: {{ euros.format(total / 100) }}</p>
            </fieldset>
            <button type="submit" :disabled="form.processing" class="w-fit rounded bg-emerald-600 px-5 py-2 font-semibold text-white disabled:opacity-50">{{ form.processing ? 'Salvataggio…' : 'Salva modifiche al PDF' }}</button>
        </form>
    </section>
</template>
