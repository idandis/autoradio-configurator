<template>
    <div class="header-snow" aria-hidden="true">
        <span
            v-for="flake in 32"
            :key="flake"
            class="header-snow__flake"
            :style="{
                left: `${(flake * 37) % 97 + 1}%`,
                '--size': `${2 + (flake * 7) % 4}px`,
                '--drift': `${(flake * 13) % 25 - 12}px`,
                animationDelay: `${(flake - 1) * 0.63}s`,
            }"
        />
        <span class="header-snow__bank" />
    </div>
</template>

<style scoped>
.header-snow {
    position: absolute;
    inset: 0;
    overflow: hidden;
    pointer-events: none;
}

.header-snow__flake {
    position: absolute;
    top: -6px;
    width: var(--size);
    height: var(--size);
    border-radius: 50%;
    background: #fff;
    opacity: 0;
    animation: snow-fall 26s linear infinite;
}

.header-snow__bank {
    position: absolute;
    inset: auto 0 0;
    height: 23px;
    background:
        radial-gradient(ellipse at 50% 100%, #fff 69%, transparent 72%) 0 0 / 63px 100% repeat-x,
        radial-gradient(ellipse at 50% 100%, #e8f4ff 69%, transparent 72%) 28px 4px / 79px 100% repeat-x,
        linear-gradient(to top, #e8f4ff 6px, transparent 6px);
    transform: translateY(100%);
    animation: snow-accumulate 26s linear infinite;
}

@keyframes snow-fall {
    0% { opacity: 0; transform: translate(0, 0); }
    2% { opacity: .9; }
    13% { opacity: .85; }
    16%, 100% { opacity: 0; transform: translate(var(--drift), 100px); }
}

@keyframes snow-accumulate {
    0%, 12%, 100% { opacity: 1; transform: translateY(100%); }
    70%, 91% { opacity: 1; transform: translateY(0); }
    99% { opacity: 0; transform: translateY(0); }
}

@media (prefers-reduced-motion: reduce) {
    .header-snow { display: none; }
}
</style>
