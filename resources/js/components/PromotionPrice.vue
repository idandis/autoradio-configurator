<script setup lang="ts">
import { computed } from 'vue';
import { christmasGiftCents } from '@/lib/promotion-price';

const props = withDefaults(defineProps<{ price: number; percentage?: number; locale?: string; christmasDiscountCents?: number }>(), { percentage: 0, locale: 'it', christmasDiscountCents: 0 });
const gift = computed(() => christmasGiftCents(props.price, props.percentage, props.christmasDiscountCents));
const format = computed(() => new Intl.NumberFormat(props.locale, { style: 'currency', currency: 'EUR' }));
const discounted = computed(() => {
    const cents = Math.round(props.price * 100);
    return (cents - Math.floor((cents * props.percentage + 50) / 100)) / 100;
});
</script>

<template>
    <span v-if="gift" class="promotion-price promotion-price--christmas">
        <span class="promotion-price">
            <del aria-label="Prezzo di listino">{{ format.format(price) }}</del>
            <del aria-label="Prezzo in offerta precedente">{{ format.format(discounted) }}</del>
        </span>
        <span class="promotion-price__gift">{{ locale === 'es' ? 'Regalo de Navidad' : 'Regalo di Natale' }} −{{ gift / 100 }} €</span>
        <strong aria-label="Prezzo finale">{{ format.format((Math.round(discounted * 100) - gift) / 100) }}</strong>
    </span>
    <span v-else class="promotion-price">
        <del v-if="percentage > 0" aria-label="Prezzo di listino">{{ format.format(price) }}</del>
        <strong v-if="percentage > 0" aria-label="Prezzo scontato">{{ format.format(discounted) }}</strong>
        <span v-else>{{ format.format(price) }}</span>
    </span>
</template>

<style scoped>
.promotion-price--christmas { flex-direction: column; align-items: flex-start; gap: .2em; }
.promotion-price__gift { color: #ff8291; font-size: .75em; font-weight: 700; }
.promotion-price--christmas strong { font-size: 1.15em; }
.promotion-price{display:inline-flex;align-items:baseline;gap:.5em;white-space:nowrap}.promotion-price del{color:#a3a3a3;font-size:1em;font-weight:inherit;text-decoration-thickness:1px}.promotion-price strong{color:#facc15;font-weight:800}
</style>
