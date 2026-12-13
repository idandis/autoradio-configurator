<script setup lang="ts">
import { ref, watch } from 'vue';

const props = defineProps<{ modelValue: string; disabled?: boolean }>();
const emit = defineEmits<{ save: [value: string, done: (saved: boolean) => void] }>();
const value = ref(props.modelValue);
let focused = false;
let dirty = false;
let waiting = false;
let deferred = false;

watch(() => props.modelValue, name => { if (!dirty && !focused) value.value = name; });
watch(() => props.disabled, disabled => { if (!disabled && deferred) save(); });

function save() {
    focused = false;
    if (!dirty) { value.value = props.modelValue; return; }
    if (props.disabled) { deferred = true; return; }
    if (waiting) return;
    deferred = false;
    waiting = true;
    const submitted = value.value;
    emit('save', submitted, saved => {
        waiting = false;
        if (saved && value.value === submitted) {
            dirty = false;
            if (!focused) value.value = props.modelValue;
        }
    });
}
</script>

<template>
    <input v-model="value" :disabled="disabled" type="text" @input="dirty = true" @focus="focused = true" @blur="save" @keydown.enter.prevent="($event.target as HTMLInputElement).blur()" />
</template>
