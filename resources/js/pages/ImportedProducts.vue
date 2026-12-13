<script setup lang="ts">
import ProductSheetLink from '@/components/ProductSheetLink.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { reactive, ref } from 'vue';
import StockProductsManager from '@/components/StockProductsManager.vue';
import CatalogPriceUpdate from '@/components/CatalogPriceUpdate.vue';
import CopyProductTitle from '@/components/CopyProductTitle.vue';

const props = defineProps<{
    productCategories: Record<string, string>;
    canRecoverDsers?: boolean;
    priceUpdate?: InstanceType<typeof CatalogPriceUpdate>['$props']['run'];
    importDates?: string[];
    errors?: Record<string, string>;
    filters: {
        category: string;
        search: string;
        date: string;
    };
    products: {
        data: Array<{
            id: number;
            handle: string;
            title: string;
            title_it: string | null;
            title_en: string | null;
            body_html: string;
            body_html_it: string;
            body_html_en: string;
            category: string;
            subtype: string | null;
        product_brand?: string | null;
        product_model?: string | null;
            brand: string | null;
            model: string | null;
            year_from: number | null;
            year_to: number | null;
            price_min: string | null;
            variants_count: number;
            variants: Array<{ id: number; title: string | null; sku: string | null; price: string | null; supplier_cost?: string | null }>;
            source_url: string | null;
            image_url: string | null;
            images: string[];
            dashboard_image_url: string | null;
            dashboard_image_urls: string[];
        }>;
        links: Array<{
            url: string | null;
            label: string;
            active: boolean;
        }>;
    };
}>();

const exportDate = ref(props.filters.date || props.importDates?.[0] || '');
const newProductOpen = ref(false);
const newProductForm = useForm({ source_url: '', category: 'screen', product_brand: '', product_model: '', brand: '', model: '', year_from: '', year_to: '' });
const createProduct = () => {
    if (newProductForm.processing) return;
    newProductForm.clearErrors();
    newProductForm.transform(data => data.category === 'screen'
        ? data
        : { ...data, brand: '', model: '', year_from: '', year_to: '' },
    ).post('/imported-products/new-from-aliexpress', { onError: () => { newProductOpen.value = true; } });
};
const openSupplier = (url: string) => { window.open(url, '_blank', 'noopener,noreferrer'); };
const filters = reactive({
    category: props.filters.category || '',
    search: props.filters.search || '',
    date: props.filters.date || '',
});
const deletingProduct = ref<number | null>(null);
const deleteProduct = (product: (typeof props.products.data)[number]) => {
    const variants = product.variants_count === 1
        ? '1 variante associata'
        : `${product.variants_count} varianti associate`;

    if (!window.confirm(`Eliminare definitivamente “${product.title}” e ${variants}?`)) {
        return;
    }

    deletingProduct.value = product.id;
    router.delete(`/imported-products/${product.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingProduct.value = null;
        },
    });
};

const applyFilters = () => {
    if (filters.date) exportDate.value = filters.date;
    router.get(
        '/imported-products',
        {
            category: filters.category || undefined,
            search: filters.search || undefined,
            date: filters.date || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const resetFilters = () => {
    filters.category = '';
    filters.search = '';
    filters.date = '';
    applyFilters();
};

const formatCategory = (value: string) => props.productCategories[value] ?? value;

const formatVehicle = (product: (typeof props.products.data)[number]) => {
    const bits = [product.brand, product.model].filter(Boolean);
    const years =
        product.year_from && product.year_to
            ? `${product.year_from} - ${product.year_to}`
            : product.year_from
              ? `${product.year_from}+`
              : null;

    if (years) bits.push(years);

    return bits.length > 0 ? bits.join(' • ') : 'N/D';
};
</script>

<template>
    <Head title="Prodotti importati" />
    <StockProductsManager class="mb-6" />
    <CatalogPriceUpdate v-if="canRecoverDsers" :run="priceUpdate" />

    <div v-if="canRecoverDsers" class="mb-6">
        <button type="button" class="rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground" @click="newProductOpen = true">NUOVO PRODOTTO</button>
    </div>

    <Dialog v-model:open="newProductOpen">
        <DialogContent class="sm:max-w-lg" @interact-outside="newProductForm.processing && $event.preventDefault()" @escape-key-down="newProductForm.processing && $event.preventDefault()">
            <DialogHeader>
                <DialogTitle>Nuovo prodotto</DialogTitle>
                <DialogDescription>Inserisci il link del prodotto AliExpress. La scheda si aprirà con descrizione, foto e varianti da verificare.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="createProduct">
                <div class="space-y-2">
                    <label for="new-product-url" class="text-sm font-medium">Link AliExpress</label>
                    <input id="new-product-url" v-model.trim="newProductForm.source_url" type="url" required placeholder="https://es.aliexpress.com/item/123456789.html" class="w-full rounded-lg border border-sidebar-border/70 bg-background px-3 py-2 text-sm" />
                    <p v-if="newProductForm.errors.source_url" class="text-sm text-red-500">{{ newProductForm.errors.source_url }}</p>
                </div>
                <label class="grid gap-1 text-sm">Categoria
                    <select v-model="newProductForm.category" class="rounded-lg border border-sidebar-border/70 bg-background px-3 py-2">
                        <option v-for="(label, category) in productCategories" :key="category" :value="category">{{ label }}</option>
                    </select>
                    <span v-if="newProductForm.errors.category" class="text-red-500">{{ newProductForm.errors.category }}</span>
                </label>
                <div v-if="newProductForm.category !== 'screen'" class="grid grid-cols-2 gap-3">
                    <label class="grid gap-1 text-sm">Marca prodotto
                        <input v-model.trim="newProductForm.product_brand" required maxlength="80" class="rounded-lg border border-sidebar-border/70 bg-background px-3 py-2" />
                        <span v-if="newProductForm.errors.product_brand" class="text-red-500">{{ newProductForm.errors.product_brand }}</span>
                    </label>
                    <label class="grid gap-1 text-sm">Modello prodotto
                        <input v-model.trim="newProductForm.product_model" required maxlength="120" class="rounded-lg border border-sidebar-border/70 bg-background px-3 py-2" />
                        <span v-if="newProductForm.errors.product_model" class="text-red-500">{{ newProductForm.errors.product_model }}</span>
                    </label>
                </div>
                <div v-else class="grid grid-cols-2 gap-3">
                    <p class="col-span-2 text-sm text-muted-foreground">Se il veicolo non viene riconosciuto, compila tutti i campi seguenti e riprova.</p>
                    <label v-for="field in (['brand', 'model', 'year_from', 'year_to'] as const)" :key="field" class="space-y-1 text-sm">
                        <span>{{ { brand: 'Marca', model: 'Modello', year_from: 'Dal', year_to: 'Al' }[field] }}</span>
                        <input v-model.trim="newProductForm[field]" :type="field.startsWith('year') ? 'number' : 'text'" class="w-full rounded-lg border border-sidebar-border/70 bg-background px-3 py-2" />
                        <span v-if="newProductForm.errors[field]" class="text-red-500">{{ newProductForm.errors[field] }}</span>
                    </label>
                </div>
                <button type="submit" :disabled="newProductForm.processing" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50">{{ newProductForm.processing ? 'Importazione in corso…' : 'Apri scheda prodotto' }}</button>
            </form>
        </DialogContent>
    </Dialog>

    <section class="rounded-xl border border-sidebar-border/70 bg-card">
        <div class="flex flex-col gap-4 border-b border-sidebar-border/70 p-6 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h1 class="text-xl font-semibold">Prodotti importati</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ filters.category ? formatCategory(filters.category) : 'Tutte le categorie' }}
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[180px_260px_160px_auto]">
                <select
                    v-model="filters.category"
                    class="rounded-lg border border-sidebar-border/70 bg-background px-4 py-2.5 text-sm"
                    @change="applyFilters"
                >
                    <option value="">Tutte le categorie</option>
                    <option v-for="(label, category) in productCategories" :key="category" :value="category">{{ label }}</option>
                </select>

                <input
                    v-model="filters.search"
                    type="search"
                    placeholder="Cerca titolo, handle, marca, modello"
                    class="rounded-lg border border-sidebar-border/70 bg-background px-4 py-2.5 text-sm"
                    @keydown.enter.prevent="applyFilters"
                />

                <input v-model="filters.date" type="date" aria-label="Data importazione" title="Data importazione" class="rounded-lg border border-sidebar-border/70 bg-background px-3 py-2.5 text-sm" @change="applyFilters" />

                <div class="flex gap-2">
                    <button
                        type="button"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                        @click="applyFilters"
                    >
                        Filtra
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-sidebar-border/70 px-4 py-2.5 text-sm"
                        @click="resetFilters"
                    >
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <form action="/imported-products/export-shopify" method="get" class="flex flex-wrap items-end gap-3 border-b border-sidebar-border/70 px-6 py-4">
            <label class="grid gap-1 text-sm">Esporta prodotti importati in data<input v-model="exportDate" name="date" type="date" required class="rounded-lg border border-sidebar-border/70 bg-background px-3 py-2" /></label>
            <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">Esporta Excel Shopify</button>
            <a href="/imported-products/export-all-radios" class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-black">Esporta tutte le radio · Excel Shopify</a>
            <a v-if="canRecoverDsers" href="/imported-products/export-blue" class="rounded-lg bg-sky-500 px-4 py-2 text-sm font-semibold text-white">Esporta Blu · Excel Shopify</a>
            <p class="w-full text-xs text-muted-foreground">«Esporta tutte le radio» include l’intero catalogo radio, con prezzi attuali, tutte le varianti, foto e metafield, indipendentemente da data, filtri e pagina. Esclude camere, dashcam, altoparlanti, accessori e bozze AutoGenesi.</p>
            <p class="w-full text-xs text-muted-foreground">Tutti i prodotti importati quel giorno, in ora italiana, indipendentemente dai filtri. Per gli import storici senza data registrata si usa la data di creazione. Trasferisci le foto su Aruba prima dell’importazione Shopify.</p>
            <p v-if="errors?.date || errors?.export_date" role="alert" class="w-full text-sm text-red-400">{{ errors?.date || errors?.export_date }}</p>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-sidebar-border/70 text-sm">
                <thead class="bg-muted/40 text-left text-muted-foreground">
                    <tr>
                        <th class="px-6 py-3 font-medium">Prodotto</th>
                        <th class="px-6 py-3 font-medium">Descrizione</th>
                        <th class="px-6 py-3 font-medium">Categoria</th>
                        <th class="px-6 py-3 font-medium">Veicolo</th>
                        <th class="px-6 py-3 font-medium">Prezzo base</th>
                        <th class="px-6 py-3 font-medium">Varianti</th>
                        <th class="px-6 py-3 text-right font-medium">Azioni</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sidebar-border/70">
                    <tr v-for="product in props.products.data" :key="product.id">
                        <td class="px-6 py-4 align-top">
                            <div class="flex items-start gap-3">
                                <img
                                    v-if="product.image_url"
                                    :src="product.image_url"
                                    :alt="product.title"
                                    class="h-12 w-12 rounded-md border border-sidebar-border/70 object-cover"
                                />
                                <div class="min-w-0">
                                    <p class="font-medium">{{ product.title }}</p>
                                    <p v-if="product.title_it" class="mt-1 text-xs text-muted-foreground"><span class="font-semibold">IT:</span> {{ product.title_it }}</p>
                                    <p v-if="product.title_en" class="mt-1 text-xs text-muted-foreground"><span class="font-semibold">EN:</span> {{ product.title_en }}</p>
                                    <p class="mt-1 break-all text-xs text-muted-foreground">
                                        {{ product.handle }}
                                    </p>
                                    <a v-if="product.source_url" :href="product.source_url" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-xs text-primary underline underline-offset-2" @click.stop.prevent="openSupplier(product.source_url)">Apri prodotto fornitore ↗</a>
                                    <CopyProductTitle :title="product.title" />
                                    <ProductSheetLink :product-id="product.id" class="ml-2" />
                                    <button type="button" :disabled="deletingProduct === product.id" class="ml-2 rounded-md border border-red-500/50 px-2 py-1 text-xs text-red-500 disabled:opacity-40" @click="deleteProduct(product)">{{ deletingProduct === product.id ? 'Eliminazione…' : 'Elimina prodotto' }}</button>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 align-top">
                            <ProductSheetLink :product-id="product.id" section="product-description">Modifica descrizione</ProductSheetLink>
                        </td>
                        <td class="px-6 py-4 align-top">
                            <div class="space-y-1">
                                <span class="inline-flex rounded-md bg-muted px-2 py-1 text-xs font-medium">
                                    {{ formatCategory(product.category) }}
                                </span>
                                <p v-if="product.subtype" class="text-xs text-muted-foreground">
                                    {{ product.subtype }}
                                </p>
                                <p v-if="product.product_brand" class="text-xs text-muted-foreground">{{ product.product_brand }} {{ product.product_model }}</p>
                            </div>
                        </td>
                        <td class="px-6 py-4 align-top text-muted-foreground">
                            {{ formatVehicle(product) }}
                            <ProductSheetLink :product-id="product.id" section="product-vehicles" class="mt-2">Modifica veicolo</ProductSheetLink>
                            <ProductSheetLink :product-id="product.id" section="product-images" class="mt-2">Foto cruscotto</ProductSheetLink>
                        </td>
                        <td class="px-6 py-4 align-top">
                            <ProductSheetLink :product-id="product.id" section="product-prices">{{ product.price_min ? `${product.price_min} €` : 'N/D' }}</ProductSheetLink>
                        </td>
                        <td class="px-6 py-4 align-top">
                            <ProductSheetLink :product-id="product.id" section="product-prices">Varianti ({{ product.variants_count }})</ProductSheetLink>
                        </td>
                        <td class="px-6 py-4 text-right align-top">

                            <button
                                type="button"
                                class="rounded-md border border-destructive/40 px-3 py-1.5 text-xs font-medium text-destructive transition hover:bg-destructive hover:text-destructive-foreground disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="deletingProduct === product.id"
                                @click="deleteProduct(product)"
                            >
                                {{ deletingProduct === product.id ? 'Eliminazione…' : 'Elimina' }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="props.products.data.length === 0">
                        <td colspan="7" class="px-6 py-10 text-center text-muted-foreground">
                            Nessun prodotto trovato con i filtri correnti.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="props.products.links.length > 3"
            class="flex flex-wrap gap-2 border-t border-sidebar-border/70 p-4"
        >
            <component
                :is="link.url ? 'a' : 'span'"
                v-for="link in props.products.links"
                :key="link.label"
                :href="link.url || undefined"
                class="rounded-md px-3 py-2 text-sm"
                :class="
                    link.active
                        ? 'bg-primary text-primary-foreground'
                        : link.url
                          ? 'border border-sidebar-border/70 hover:bg-accent'
                          : 'text-muted-foreground'
                "
                v-html="link.label"
            />
        </div>
    </section>
</template>
