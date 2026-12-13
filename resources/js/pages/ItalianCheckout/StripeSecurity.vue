<script setup lang="ts">
import stripeBadge from '../../../images/powered-by-stripe-white.svg?inline';

defineProps<{ en?: boolean; es: boolean }>();
</script>

<template>
    <div class="flex flex-col items-center gap-4 rounded-2xl border border-neutral-700 bg-neutral-900 p-4 text-center sm:flex-row sm:text-left">
        <svg class="h-10 w-10 shrink-0 text-[#ffcc00]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 2 3 6v6c0 5 5 8 9 10 4-2 9-5 9-10V6zM8 12l3 3 5-6" />
        </svg>
        <div class="flex-1">
            <h2 class="font-bold text-white">{{ en ? 'Secure payment' : es ? 'Pago seguro y protegido' : 'Pagamento sicuro e protetto' }}</h2>
            <p class="mt-1 text-sm text-neutral-300">{{ en ? 'Stripe securely processes your payment details.' : es ? 'Stripe procesa tus datos de pago de forma segura.' : 'Stripe elabora i tuoi dati di pagamento in modo sicuro.' }}</p>
        </div>
        <a href="https://stripe.com/" target="_blank" rel="noopener noreferrer" class="shrink-0 rounded focus-visible:ring-2 focus-visible:ring-amber-400">
            <img :src="stripeBadge" width="150" height="34" alt="Powered by Stripe" />
        </a>
    </div>
</template>
