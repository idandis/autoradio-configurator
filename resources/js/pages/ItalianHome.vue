<script setup lang="ts">
import { onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import HomeBetaContent from '@/components/HomeBetaContent.vue';
import ItalianStoreHeader from '@/components/ItalianStoreHeader.vue';
import ItalianStoreFooter from '@/components/ItalianStoreFooter.vue';
import { trackVisitorEntry } from '@/lib/visitorStatistics';

defineProps<{ stockProducts: InstanceType<typeof HomeBetaContent>['$props']['products'] }>();

function navigate(url: string) { window.location.assign(url); }

onMounted(() => {
    document.documentElement.lang = 'it';
    void trackVisitorEntry('it');
});
</script>

<template>
    <Head title="Autoradio Italiano · Home" />
    <div class="min-h-screen w-full max-w-full overflow-x-clip bg-[#121212] text-white">
        <ItalianStoreHeader :cart-count="0" @cart="navigate('/configurator?lang=it&cart=1')" />
        <HomeBetaContent :products="stockProducts" @select="product => navigate(`/configurator?lang=it&stock=${product.id}`)" />
        <ItalianStoreFooter />
    </div>
</template>
