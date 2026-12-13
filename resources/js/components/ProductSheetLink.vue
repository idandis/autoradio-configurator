<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

defineProps<{ productId?: number | null; section?: string }>();
const page = usePage();
</script>

<template>
    <a v-if="productId && page.props.auth?.user?.is_admin" :href="`/imported-products/${productId}/sheet${section ? `#${section}` : ''}`"
        class="inline-flex w-fit items-center rounded-md border border-current px-3 py-1.5 text-xs font-semibold hover:underline"
        @click.stop><slot>Modifica scheda</slot></a>
</template>
