<script setup>
const flakes = Array.from({ length: 200 }, (_, index) => ({
    left: `${Math.random() * 98 + 1}%`,
    '--size': `${2 + Math.random() * 3}px`,
    '--drift': `${Math.random() * 44 - 22}px`,
    '--flight': `${45 + Math.random() * 50}%`,
    '--flake-opacity': 0.45 + Math.random() * 0.5,
    animationDelay: `${(index + Math.random()) * 0.32}s`,
}));
</script>

<template>
    <div class="header-snow" aria-hidden="true">
        <span class="header-snow__tree" />
        <span class="header-snow__snowman"><span /></span>
        <span
            v-for="(style, index) in flakes"
            :key="index"
            class="header-snow__flake"
            :style="style"
        />
        <span class="header-snow__bank" />
    </div>
</template>

<style scoped>
.header-snow {
    --snow-cycle: 80s;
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
    opacity: var(--flake-opacity);
    animation: snow-fall var(--snow-cycle) linear infinite;
}

.header-snow__tree {
    position: absolute;
    right: 20%;
    bottom: 14px;
    width: 35px;
    height: 45px;
    background: linear-gradient(90deg, #6f432c, #a8714d) center bottom / 6px 12px no-repeat;
}

.header-snow__tree::before {
    position: absolute;
    inset: 5px 0 5px;
    background:
        radial-gradient(circle at 48% 24%, #ffdb66 1.5px, transparent 2px),
        radial-gradient(circle at 39% 51%, #ff647b 1.6px, transparent 2.2px),
        radial-gradient(circle at 62% 61%, #77dcff 1.6px, transparent 2.2px),
        radial-gradient(circle at 30% 79%, #ffdb66 1.6px, transparent 2.2px),
        radial-gradient(circle at 69% 86%, #ff647b 1.7px, transparent 2.3px),
        linear-gradient(120deg, #56ab66, #18593a 70%);
    clip-path: polygon(50% 0, 76% 38%, 66% 38%, 89% 67%, 76% 67%, 100% 100%, 0 100%, 24% 67%, 11% 67%, 34% 38%, 24% 38%);
    content: "";
}

.header-snow__tree::after {
    position: absolute;
    top: 0;
    left: calc(50% - 5px);
    width: 10px;
    height: 10px;
    background: #ffe085;
    clip-path: polygon(50% 0, 63% 34%, 100% 38%, 72% 62%, 79% 100%, 50% 80%, 21% 100%, 28% 62%, 0 38%, 37% 34%);
    content: "";
}

.header-snow__snowman {
    position: absolute;
    bottom: 13px;
    left: 21%;
    width: 31px;
    height: 45px;
    background:
        radial-gradient(circle at 50% 54%, #253449 1px, transparent 2px),
        radial-gradient(circle at 50% 66%, #253449 1px, transparent 2px),
        radial-gradient(ellipse at 50% 50%, #fff 61%, #d2e8fa 69%, transparent 72%) center 15px / 22px 18px no-repeat,
        radial-gradient(ellipse at 50% 50%, #fff 62%, #d2e8fa 69%, transparent 72%) center bottom / 31px 23px no-repeat;
    clip-path: inset(100% 0 0);
    animation: snowman-form var(--snow-cycle) linear infinite;
}

.header-snow__snowman > span {
    position: absolute;
    top: 3px;
    left: 7px;
    width: 17px;
    height: 16px;
    border-radius: 50%;
    background:
        radial-gradient(circle at 36% 40%, #253449 1px, transparent 1.5px),
        radial-gradient(circle at 66% 40%, #253449 1px, transparent 1.5px),
        radial-gradient(circle at 38% 30%, #fff 48%, #d2e8fa);
}

.header-snow__snowman > span::before {
    position: absolute;
    top: 8px;
    left: 8px;
    width: 8px;
    height: 4px;
    background: #ff944d;
    clip-path: polygon(0 0, 100% 65%, 0 100%);
    content: "";
}

.header-snow__snowman::after {
    position: absolute;
    top: 16px;
    left: 7px;
    width: 18px;
    height: 4px;
    border-radius: 4px;
    background: #d53950;
    transform: rotate(-8deg);
    content: "";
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
    animation: snow-accumulate var(--snow-cycle) linear infinite;
}

@keyframes snow-fall {
    0% {
        transform: translate(0, 0);
        animation-timing-function: linear(0, 1 var(--flight), 1);
    }

    15%, 100% { transform: translate(var(--drift), 104px); }
}

@keyframes snow-accumulate {
    0%, 7%, 100% { opacity: 1; transform: translateY(100%); }
    84%, 94% { opacity: 1; transform: translateY(0); }
    99% { opacity: 0; transform: translateY(0); }
}

@keyframes snowman-form {
    0%, 12%, 100% { opacity: 1; clip-path: inset(100% 0 0); }
    36% { clip-path: inset(52% 0 0); }
    61% { clip-path: inset(34% 0 0); }
    84%, 94% { opacity: 1; clip-path: inset(0); }
    99% { opacity: 0; clip-path: inset(0); }
}

@media (prefers-reduced-motion: reduce) {
    .header-snow__flake,
    .header-snow__bank { display: none; }
    .header-snow__snowman { clip-path: none; animation: none; }
}
</style>
