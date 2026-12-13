<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import ItalianStoreHeader from '@/components/ItalianStoreHeader.vue';
import ItalianStoreFooter from '@/components/ItalianStoreFooter.vue';
const page = usePage();
const locale = page.props.checkoutLocale === 'en' ? 'en' : page.props.checkoutLocale === 'es' ? 'es' : 'it';
const isItalianStore = computed(() => page.props.storeBrand ? page.props.storeBrand === 'italiano' : locale === 'it');
</script>
<template>
    <div class="min-h-screen bg-[#121212] text-neutral-100">
        <ItalianStoreHeader v-if="isItalianStore" />
        <header v-else class="border-b border-neutral-800 pt-[clamp(42px,calc(6vw-16px),68px)]">
            <div class="mx-auto grid max-w-6xl items-center justify-items-center gap-3 px-5 py-5 md:grid-cols-[1fr_auto_1fr]">
                <a :href="locale === 'en' ? 'https://www.autoradiocanario.com/en' : 'https://www.autoradiocanario.com/'" class="md:col-start-2">
                    <img src="/images/logo.png" alt="Autoradio Canario" width="180" height="121" class="h-16 w-24 object-contain" />
                </a>
                <span class="rounded-full border border-amber-400/40 px-3 py-1 text-xs text-amber-300 md:justify-self-end">{{ page.props.isTest ? (locale === 'en' ? 'Test mode · no charge' : locale === 'es' ? 'Modo de prueba · ningún cargo' : 'Modalità prova · nessun addebito') : (locale === 'en' ? 'Secure payment · Stripe' : locale === 'es' ? 'Pago seguro · Stripe' : 'Pagamento sicuro · Stripe') }}</span>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-5 py-8 sm:py-12"><slot /></main>
        <ItalianStoreFooter v-if="isItalianStore" />
    </div>
</template>
