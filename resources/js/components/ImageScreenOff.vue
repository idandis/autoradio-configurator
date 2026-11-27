<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

type Point = { x: number; y: number };

const props = defineProps<{ src: string; busy: boolean; error?: string }>();
const emit = defineEmits<{ save: [file: File]; cancel: [] }>();
const canvas = ref<HTMLCanvasElement | null>(null);
const corners = ref<Point[]>([]);
const gloss = ref(35);
const ready = ref(false);
const error = ref('');
const dragging = ref<number | null>(null);
let source: HTMLImageElement;

const valid = computed(() => {
    if (corners.value.length !== 4 || !canvas.value) return false;
    const p = corners.value;
    const turns = p.map((a, i) => {
        const b = p[(i + 1) % 4], c = p[(i + 2) % 4];
        return (b.x - a.x) * (c.y - b.y) - (b.y - a.y) * (c.x - b.x);
    });
    const area = Math.abs(p.reduce((sum, a, i) => sum + a.x * p[(i + 1) % 4].y - p[(i + 1) % 4].x * a.y, 0)) / 2;
    return turns.every(n => n > 0) || turns.every(n => n < 0) ? area > canvas.value.width * canvas.value.height * 0.001 : false;
});

const draw = (ctx: CanvasRenderingContext2D, guides: boolean) => {
    const c = ctx.canvas;
    ctx.clearRect(0, 0, c.width, c.height);
    ctx.drawImage(source, 0, 0);
    const p = corners.value;
    if (valid.value) {
        const at = (u: number, v: number): Point => ({
            x: (1 - v) * ((1 - u) * p[0].x + u * p[1].x) + v * ((1 - u) * p[3].x + u * p[2].x),
            y: (1 - v) * ((1 - u) * p[0].y + u * p[1].y) + v * ((1 - u) * p[3].y + u * p[2].y),
        });
        ctx.save();
        ctx.beginPath(); p.forEach((a, i) => i ? ctx.lineTo(a.x, a.y) : ctx.moveTo(a.x, a.y)); ctx.closePath(); ctx.clip();
        const top = at(0.5, 0), bottom = at(0.5, 1);
        const glass = ctx.createLinearGradient(top.x, top.y, bottom.x, bottom.y);
        glass.addColorStop(0, '#222b34'); glass.addColorStop(0.12, '#0e141b');
        glass.addColorStop(0.48, '#030509'); glass.addColorStop(1, '#070a0f');
        ctx.fillStyle = glass; ctx.fillRect(0, 0, c.width, c.height);
        const a = at(0.06, 0), b = at(0.31, 0), d = at(0.53, 1), e = at(0.26, 1);
        const reflection = ctx.createLinearGradient(a.x, a.y, d.x, d.y);
        const alpha = gloss.value / 1000;
        reflection.addColorStop(0, `rgba(240,248,255,${alpha * 2})`);
        reflection.addColorStop(0.55, `rgba(240,248,255,${alpha})`);
        reflection.addColorStop(1, 'rgba(240,248,255,0)');
        ctx.fillStyle = reflection;
        ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.lineTo(d.x, d.y); ctx.lineTo(e.x, e.y); ctx.closePath(); ctx.fill();
        ctx.beginPath(); ctx.moveTo(p[0].x, p[0].y); ctx.lineTo(p[1].x, p[1].y);
        ctx.strokeStyle = `rgba(245,250,255,${alpha * 3})`;
        ctx.lineWidth = Math.max(1, Math.min(c.width, c.height) * 0.002); ctx.stroke();
        ctx.restore();
    }
    if (!guides) return;
    ctx.save();
    ctx.beginPath(); p.forEach((a, i) => i ? ctx.lineTo(a.x, a.y) : ctx.moveTo(a.x, a.y));
    if (p.length === 4) ctx.closePath();
    ctx.setLineDash([Math.max(5, c.width / 150), Math.max(4, c.width / 220)]);
    ctx.strokeStyle = valid.value ? '#48e5a3' : '#ffb347';
    ctx.lineWidth = Math.max(2, c.width / 500); ctx.stroke(); ctx.setLineDash([]);
    p.forEach((a, i) => {
        ctx.beginPath(); ctx.arc(a.x, a.y, Math.max(6, c.width / 110), 0, Math.PI * 2);
        ctx.fillStyle = '#ffffff'; ctx.fill(); ctx.lineWidth = Math.max(2, c.width / 500);
        ctx.strokeStyle = '#111827'; ctx.stroke();
        ctx.fillStyle = '#111827'; ctx.font = `bold ${Math.max(10, c.width / 55)}px Arial`;
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(String(i + 1), a.x, a.y);
    });
    ctx.restore();
};

const render = () => {
    if (ready.value && canvas.value) draw(canvas.value.getContext('2d')!, true);
};

onMounted(() => {
    source = new Image();
    source.onload = () => {
        if (!canvas.value) return;
        canvas.value.width = source.naturalWidth; canvas.value.height = source.naturalHeight;
        ready.value = true; render();
    };
    source.onerror = () => { error.value = 'Immagine non disponibile.'; };
    const url = new URL(props.src, window.location.href);
    source.src = ['http:', 'https:'].includes(url.protocol) ? url.pathname + url.search : props.src;
});

const point = (event: PointerEvent): Point => {
    const c = canvas.value!, r = c.getBoundingClientRect();
    return {
        x: Math.max(0, Math.min(c.width, (event.clientX - r.left) * c.width / r.width)),
        y: Math.max(0, Math.min(c.height, (event.clientY - r.top) * c.height / r.height)),
    };
};

const start = (event: PointerEvent) => {
    if (!ready.value || props.busy || event.button !== 0) return;
    const p = point(event), c = canvas.value!;
    if (corners.value.length < 4) corners.value.push(p);
    else {
        const radius = 24 * c.width / c.getBoundingClientRect().width;
        const i = corners.value.findIndex(a => Math.hypot(a.x - p.x, a.y - p.y) < radius);
        if (i >= 0) { dragging.value = i; c.setPointerCapture(event.pointerId); }
    }
    render();
};
const move = (event: PointerEvent) => {
    if (dragging.value === null || props.busy) return;
    corners.value[dragging.value] = point(event); render();
};

const save = () => {
    if (!valid.value || props.busy || !canvas.value) return;
    error.value = '';
    try {
        const out = document.createElement('canvas');
        out.width = canvas.value.width; out.height = canvas.value.height;
        draw(out.getContext('2d')!, false);
        out.toBlob(blob => {
            if (!blob || blob.size > 16 * 1024 * 1024) { error.value = 'Immagine troppo grande (massimo 16 MB).'; return; }
            emit('save', new File([blob], 'schermo-spento.png', { type: 'image/png' }));
        }, 'image/png');
    } catch { error.value = 'Salvataggio non riuscito. Riapri la foto e riprova.'; }
};
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" @keydown.esc="!busy && emit('cancel')">
            <section role="dialog" aria-modal="true" aria-label="Oscura schermo" class="max-h-[95vh] w-[min(95vw,900px)] overflow-y-auto rounded-xl border bg-background p-5 text-foreground shadow-xl">
                <h2 class="font-semibold">Oscura schermo</h2>
                <p class="mt-2 text-sm text-muted-foreground">Clicca i quattro angoli interni del display, in ordine: alto sinistra, alto destra, basso destra, basso sinistra. Trascina i punti per correggere la selezione.</p>
                <div class="my-3 flex flex-wrap items-center gap-4 text-sm">
                    <label class="flex items-center gap-2">Riflesso lucido<input v-model.number="gloss" type="range" min="0" max="100" :disabled="busy" @input="render" />{{ gloss }}%</label>
                    <button type="button" class="rounded border px-3 py-1" :disabled="busy || !corners.length" @click="corners = []; render()">Ricomincia selezione</button>
                </div>
                <canvas ref="canvas" class="mx-auto block h-auto max-h-[65vh] max-w-full touch-none cursor-crosshair" @pointerdown="start" @pointermove="move" @pointerup="dragging = null" @pointercancel="dragging = null" />
                <p v-if="corners.length === 4 && !valid" role="alert" class="mt-3 text-sm text-amber-500">I quattro punti devono delimitare il display senza incrociarsi.</p>
                <p v-if="error || props.error" role="alert" class="mt-3 text-sm text-red-600">{{ error || props.error }}</p>
                <div class="mt-4 flex justify-end gap-3"><button type="button" class="rounded border px-4 py-2" :disabled="busy" @click="emit('cancel')">Annulla</button><button type="button" class="rounded bg-foreground px-4 py-2 text-background disabled:opacity-50" :disabled="busy || !valid" @click="save">{{ busy ? 'Salvataggio…' : 'Salva foto' }}</button></div>
            </section>
        </div>
    </Teleport>
</template>
