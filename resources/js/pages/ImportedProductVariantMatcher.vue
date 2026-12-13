<script setup lang="ts">
import ProductSheetLink from '@/components/ProductSheetLink.vue';
import { Head } from '@inertiajs/vue3';
import CatalogVariantMatcher from '@/components/CatalogVariantMatcher.vue';

defineProps<{ product: { id: number; title: string }; allowReplacement: boolean; draft?: boolean }>();

</script>

<template>
    <Head :title="`Varianti · ${product.title}`" />
    <main class="w-full space-y-4 p-4 lg:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Varianti · {{ product.title }}</h1>
                <ProductSheetLink v-if="!draft" :product-id="product.id" />
                <p class="text-sm text-muted-foreground">Confronto tra varianti app e AliExpress</p>
            </div>
        </div>
        <CatalogVariantMatcher :product-id="product.id" :allow-replacement="allowReplacement" :draft="draft" auto-load />
    </main>
</template>
