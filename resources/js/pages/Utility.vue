<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';

defineProps<{ local: boolean }>();

const voiceFile = ref<File | null>(null);
const voiceBusy = ref(false);
const voiceError = ref('');
const voiceResult = ref<{ transcript: string; translation: string | null } | null>(null);
const selectVoice = (event: Event) => {
    voiceFile.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    voiceResult.value = null;
    voiceError.value = '';
};
const translateVoice = async () => {
    if (!voiceFile.value || voiceBusy.value) return;
    voiceBusy.value = true;
    voiceError.value = '';
    const data = new FormData();
    data.append('audio', voiceFile.value);
    try {
        const response = await axios.post('/dashboard/utility/translate-voice', data);
        voiceResult.value = response.data;
        voiceError.value = response.data.message ?? '';
    } catch (error) {
        voiceError.value = axios.isAxiosError(error)
            ? error.response?.data?.message ?? 'Elaborazione del vocale non riuscita.'
            : 'Elaborazione del vocale non riuscita.';
    } finally {
        voiceBusy.value = false;
    }
};
</script>

<template>
    <Head title="Utility" />
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 lg:p-8">
        <h1 class="text-3xl font-semibold tracking-tight">Utility</h1>
        <section v-if="local" class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Trascrivi e traduci un vocale</h2>
            <p class="text-sm text-muted-foreground">Carica un vocale WhatsApp Ogg di massimo 2 minuti e 12 MB. L’audio viene trascritto sul Mac. Il testo viene inviato a OpenAI per la traduzione.</p>
            <form class="flex flex-wrap items-center gap-3" @submit.prevent="translateVoice">
                <input type="file" accept=".ogg,.oga,.opus,.oqg,audio/ogg" aria-label="Vocale WhatsApp" :disabled="voiceBusy" @change="selectVoice" />
                <button type="submit" :disabled="!voiceFile || voiceBusy" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">
                    {{ voiceBusy ? 'Elaborazione in corso…' : 'Trascrivi e traduci' }}
                </button>
            </form>
            <p v-if="voiceError" role="alert" class="text-sm text-red-500">{{ voiceError }}</p>
            <div v-if="voiceResult" class="grid gap-4 md:grid-cols-2" aria-live="polite">
                <label class="grid gap-1 text-sm font-medium">Trascrizione originale
                    <textarea :value="voiceResult.transcript" readonly rows="6" class="w-full rounded-lg border bg-background p-3 font-normal" />
                </label>
                <label v-if="voiceResult.translation" class="grid gap-1 text-sm font-medium">Traduzione italiana
                    <textarea :value="voiceResult.translation" readonly rows="6" class="w-full rounded-lg border bg-background p-3 font-normal" />
                </label>
            </div>
        </section>

        <p v-else class="text-sm text-muted-foreground">La trascrizione dei vocali è disponibile nell’installazione locale.</p>
    </div>
</template>
