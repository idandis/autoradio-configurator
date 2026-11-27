<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { contrastMask } from '@/lib/product-cutout';
const props = defineProps<{ src: string; busy: boolean; error?: string }>();
const emit = defineEmits<{ save: [points: number[][]]; automatic: [mask: File]; colored: [photo: File]; interrupt: []; cancel: [] }>();
const image = ref<HTMLImageElement | null>(null);
const width = ref(0), height = ref(0);
const points = ref<number[][]>([]);
const mode = ref<'manual' | 'auto'>('manual');
const tolerance = ref(40);
const removeHoles = ref(true);
const preview = ref<HTMLCanvasElement | null>(null);
const autoError = ref('');
const showColors = ref(false), color = ref('#121212');
const colors = ['#121212', '#ffffff', '#e5e7eb', '#36546b', '#2374a6', '#d9a05b', '#b7875d', '#56735c'];
const autoBounds = ref<{ x: number; y: number; w: number; h: number } | null>(null);
let maskCanvas: HTMLCanvasElement | null = null;
const prepare = () => {
    if (mode.value !== 'auto' || !image.value || !width.value || !preview.value) return;
    autoError.value = ''; maskCanvas = null; autoBounds.value = null;
    try {
        if (width.value * height.value > 16000000) throw new Error('Foto troppo grande per lo scontorno automatico.');
        const c = preview.value; c.width = width.value; c.height = height.value;
        const ctx = c.getContext('2d')!; ctx.drawImage(image.value, 0, 0);
        const pixels = ctx.getImageData(0, 0, c.width, c.height);
        const mask = contrastMask(pixels.data, c.width, c.height, tolerance.value, removeHoles.value);
        maskCanvas = document.createElement('canvas'); maskCanvas.width = c.width; maskCanvas.height = c.height;
        const mc = maskCanvas.getContext('2d')!, mp = mc.createImageData(c.width, c.height);
        let left = c.width, top = c.height, right = -1, bottom = -1;
        for (let i = 0; i < mask.length; i++) {
            mp.data[i * 4] = mp.data[i * 4 + 1] = mp.data[i * 4 + 2] = mask[i] ? 255 : 0;
            mp.data[i * 4 + 3] = 255;
            if (!mask[i]) pixels.data[i * 4 + 3] = 0;
            else { const x = i % c.width, y = Math.floor(i / c.width); left = Math.min(left, x); top = Math.min(top, y); right = Math.max(right, x); bottom = Math.max(bottom, y); }
        }
        if (right < left) throw new Error('Nessun prodotto rilevato nel contorno.');
        autoBounds.value = { x: left, y: top, w: right - left + 1, h: bottom - top + 1 };
        mc.putImageData(mp, 0, 0); ctx.putImageData(pixels, 0, 0);
    } catch (e) { maskCanvas = null; autoError.value = e instanceof Error ? e.message : 'Scontorno non disponibile.'; }
};
watch([mode, tolerance, removeHoles], prepare, { flush: 'post' });
const automatic = () => {
    if (!maskCanvas || props.busy) return;
    maskCanvas.toBlob(blob => {
        if (!blob || blob.size > 8 * 1024 * 1024) { autoError.value = 'Maschera troppo grande.'; return; }
        emit('automatic', new File([blob], 'contorno.png', { type: 'image/png' }));
    }, 'image/png');
};
const colored = () => {
    if (props.busy || !image.value || !width.value) return;
    const b = mode.value === 'auto' ? autoBounds.value : points.value.length >= 3 ? {
        x: Math.min(...points.value.map(p => p[0])), y: Math.min(...points.value.map(p => p[1])),
        w: Math.max(...points.value.map(p => p[0])) - Math.min(...points.value.map(p => p[0])),
        h: Math.max(...points.value.map(p => p[1])) - Math.min(...points.value.map(p => p[1])),
    } : null;
    if (!b || !b.w || !b.h || (mode.value === 'auto' && !preview.value)) return;
    const c = document.createElement('canvas'); c.width = c.height = 1024;
    const ctx = c.getContext('2d')!;
    ctx.fillStyle = color.value; ctx.fillRect(0, 0, c.width, c.height);
    const scale = Math.min(900 / b.w, 900 / b.h), x = (c.width - b.w * scale) / 2, y = (c.height - b.h * scale) / 2;
    if (mode.value === 'manual') {
        ctx.save(); ctx.beginPath();
        points.value.forEach((p, i) => { const px = x + (p[0] - b.x) * scale, py = y + (p[1] - b.y) * scale; if (i) ctx.lineTo(px, py); else ctx.moveTo(px, py); });
        ctx.closePath(); ctx.clip();
    }
    ctx.drawImage(mode.value === 'auto' ? preview.value! : image.value, b.x, b.y, b.w, b.h, x, y, b.w * scale, b.h * scale);
    if (mode.value === 'manual') ctx.restore();
    c.toBlob(blob => {
        if (!blob || blob.size > 16 * 1024 * 1024) { autoError.value = 'Immagine troppo grande.'; return; }
        emit('colored', new File([blob], 'sfondo-colorato.png', { type: 'image/png' }));
    }, 'image/png');
};
const failed = ref(false);
const outline = computed(() => points.value.map(p => p.join(',')).join(' '));
const src = computed(() => { const u = new URL(props.src, window.location.href); return u.pathname + u.search; });
const loaded = () => { width.value = image.value!.naturalWidth; height.value = image.value!.naturalHeight; prepare(); };
const add = (e: MouseEvent) => {
    if (mode.value !== 'manual' || props.busy || !width.value || points.value.length >= 100) return;
    const r = image.value!.getBoundingClientRect();
    points.value.push([Math.max(0, Math.min(width.value - 1, Math.round((e.clientX - r.left) * width.value / r.width))),
        Math.max(0, Math.min(height.value - 1, Math.round((e.clientY - r.top) * height.value / r.height)))]);
};
</script>
<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" @keydown.esc="!busy && emit('cancel')">
            <section role="dialog" aria-modal="true" aria-label="Contorno pantalla" class="max-h-[95vh] w-[min(95vw,850px)] overflow-y-auto rounded-xl border bg-background p-5 text-foreground">
                <h2 class="font-semibold">Seleziona il contorno della pantalla</h2>
                <label class="my-3 flex items-center gap-3 text-sm">Contorno<select v-model="mode" :disabled="busy" class="rounded border bg-background px-3 py-2"><option value="manual">Con punti</option><option value="auto">Automatico per contrasto</option></select></label>
                <p v-if="mode === 'auto'" class="my-3 text-sm">Per foto con sfondo chiaro uniforme: segue il contrasto e conserva la figura principale. Verifica l’anteprima; aumenta la sensibilità per togliere più sfondo, riducila per conservare dettagli chiari. L’AI analizza l’orientamento, crea il supporto di pietra e poi il paesaggio canario. La radio resta quella della foto originale.</p>
                <label v-if="mode === 'auto'" class="my-3 flex items-center gap-3 text-sm">Sensibilità<input v-model.number="tolerance" :disabled="busy" type="range" min="10" max="100" step="1" />{{ tolerance }}</label>
                <label v-if="mode === 'auto'" class="my-3 flex items-center gap-2 text-sm"><input v-model="removeHoles" :disabled="busy" type="checkbox" />Rendi trasparenti i vuoti bianchi interni</label>
                <p v-if="mode === 'manual'" class="my-3 text-sm">Clicca lungo il bordo esterno, in ordine. Includi solo la pantalla e la sua cornice. L’AI analizza l’orientamento, crea il supporto di pietra con ombra e poi il paesaggio di Gran Canaria con dune, sole pieno e cielo azzurro. La radio resta quella della foto originale.</p>
                <div class="my-3 flex flex-wrap items-center gap-3">
                    <button type="button" class="rounded bg-foreground px-3 py-2 text-background disabled:opacity-50" :disabled="busy || failed || (mode === 'manual' ? points.length < 3 : !autoBounds || !!autoError)" @click="mode === 'manual' ? emit('save', points) : automatic()">Genera sfondo canario</button>
                    <button type="button" class="rounded border px-3 py-2 disabled:opacity-50" :disabled="busy || failed || (mode === 'manual' ? points.length < 3 : !autoBounds || !!autoError)" @click="showColors = !showColors">Sfondo colorato</button>
                    <button v-if="busy" type="button" class="rounded bg-red-600 px-3 py-2 text-white" @click="emit('interrupt')">Interrompi</button>
                </div>
                <div v-if="showColors" class="my-3 flex flex-wrap items-center gap-2" aria-label="Scegli colore dello sfondo">
                    <button v-for="swatch in colors" :key="swatch" type="button" :aria-label="`Colore ${swatch}`" :aria-pressed="color === swatch" class="h-8 w-8 rounded border-2" :class="color === swatch ? 'border-blue-500' : 'border-muted'" :style="{ backgroundColor: swatch }" @click="color = swatch" />
                    <input v-model="color" type="color" aria-label="Colore personalizzato" class="h-8 w-10" />
                    <button type="button" class="rounded border px-3 py-2 text-sm disabled:opacity-50" :disabled="busy" @click="colored">Applica colore</button>
                </div>
                <div :class="mode === 'auto' ? 'hidden' : ''" class="relative mx-auto w-fit max-w-full cursor-crosshair" @click="add">
                    <img ref="image" :src="src" alt="Pantalla da scontornare" class="block max-h-[60vh] max-w-full" :draggable="false" @load="loaded" @error="failed = true" />
                    <svg v-if="width" :viewBox="`0 0 ${width} ${height}`" class="pointer-events-none absolute inset-0 h-full w-full">
                        <polygon v-if="points.length > 2" :points="outline" fill="rgb(255 220 0 / 15%)" stroke="#ffdd00" :stroke-width="width / 300" />
                        <polyline v-else :points="outline" fill="none" stroke="#ffdd00" :stroke-width="width / 300" />
                        <circle v-for="(p, i) in points" :key="i" :cx="p[0]" :cy="p[1]" :r="width / 150" fill="#ffdd00" />
                    </svg>
                </div>
                <canvas v-show="mode === 'auto'" ref="preview" aria-label="Anteprima contorno automatico" class="mx-auto block max-h-[60vh] max-w-full" style="background:repeating-conic-gradient(#bbb 0% 25%, #eee 0% 50%) 0 / 20px 20px" />
                <p v-if="autoError" role="alert" class="mt-3 text-sm text-red-600">{{ autoError }}</p>
                <p v-if="error || failed" role="alert" class="mt-3 text-sm text-red-600">{{ error || 'Foto non disponibile.' }}</p>
                <div class="mt-4 flex flex-wrap justify-end gap-3">
                    <button v-if="mode === 'manual'" type="button" class="rounded border px-3 py-2" :disabled="busy || !points.length" @click="points.pop()">Annulla punto</button>
                    <button type="button" class="rounded border px-3 py-2" :disabled="busy" @click="points = []; prepare()">Ricomincia</button>
                    <button type="button" class="rounded border px-3 py-2" :disabled="busy" @click="emit('cancel')">Chiudi</button>
                </div>
            </section>
        </div>
    </Teleport>
</template>
