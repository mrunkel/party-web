<script setup>
import QRCode from 'qrcode';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { pollState } from '../lib/api';
import { startFireworks } from '../lib/fireworks';

const props = defineProps({ state: Object });
const party = ref(props.state);
let offset = party.value.now - Date.now();
// Rehearse with /display?in=70 to jump to 70 seconds before midnight.
const rehearse = Number(new URLSearchParams(location.search).get('in'));
const rehearsedMidnight = rehearse ? Date.now() + rehearse * 1000 : null;

const left = ref(Infinity);
const measure = () => (left.value = ((rehearsedMidnight ?? party.value.midnight - offset) - Date.now()) / 1000);
measure();
const phase = computed(() => (left.value <= 0 && left.value > -300 ? 'fireworks' : left.value > 0 && left.value <= 60 ? 'final' : 'photos'));
const seconds = computed(() => Math.ceil(left.value));
const clock = computed(() => `${Math.floor(seconds.value / 60)}:${String(seconds.value % 60).padStart(2, '0')}`);
// Half a year on is the new year in every time zone.
const year = computed(() => new Date(party.value.midnight + 180 * 86400000).getFullYear());

const slide = ref(null);
const qr = ref('');
const canvas = ref(null);
let fresh = [];
let bag = [];
let newest = Math.max(0, ...party.value.media.map((m) => m.id));
let timer;
let alive = true;

function pickNext() {
    const live = new Map(party.value.media.map((m) => [m.id, m]));
    while (fresh.length) {
        const id = fresh.pop();
        if (live.has(id)) { bag = bag.filter((b) => b !== id); return live.get(id); }
    }
    bag = bag.filter((id) => live.has(id));
    if (!bag.length) {
        bag = [...live.keys()];
        for (let i = bag.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [bag[i], bag[j]] = [bag[j], bag[i]];
        }
        if (bag.length > 1 && bag.at(-1) === slide.value?.id) bag.reverse();
    }
    return live.get(bag.pop());
}

async function advance() {
    clearTimeout(timer);
    if (!alive) return;
    const item = pickNext();
    if (item?.type === 'photo') {
        const image = new Image();
        image.src = item.url;
        await image.decode().catch(() => {});
        if (!alive) return;
    }
    slide.value = item ? { ...item, key: Math.random() } : null;
    timer = setTimeout(advance, !item ? 1000 : item.type === 'video' ? 30000 : 8000);
}

watch([phase, canvas], (_, __, cleanup) => {
    if (phase.value === 'fireworks' && canvas.value) cleanup(startFireworks(canvas.value));
}, { flush: 'post' });

let stop;
let ticker;
onMounted(async () => {
    qr.value = await QRCode.toDataURL(party.value.joinUrl, { width: 400, margin: 1 });
    ticker = setInterval(measure, 100);
    stop = pollState((s) => {
        offset = s.now - Date.now();
        fresh.push(...s.media.map((m) => m.id).filter((id) => id > newest).sort((a, b) => a - b));
        newest = Math.max(newest, ...s.media.map((m) => m.id));
        party.value = s;
    }, 3000);
    advance();
    navigator.wakeLock?.request('screen').catch(() => {});
});
onBeforeUnmount(() => { alive = false; stop?.(); clearInterval(ticker); clearTimeout(timer); });
</script>

<template>
    <main class="fixed inset-0 cursor-none overflow-hidden bg-night">
        <template v-if="phase === 'photos'">
            <Transition enter-active-class="transition-opacity duration-1000" leave-active-class="transition-opacity duration-1000" enter-from-class="opacity-0" leave-to-class="opacity-0">
                <div v-if="slide" :key="slide.key" class="absolute inset-0">
                    <template v-if="slide.type === 'photo'">
                        <img :src="slide.url" alt="" class="absolute inset-0 size-full scale-110 object-cover opacity-40 blur-3xl">
                        <img :src="slide.url" alt="" class="absolute inset-0 size-full object-contain">
                    </template>
                    <video v-else :src="slide.url" autoplay muted playsinline class="absolute inset-0 size-full object-contain" @ended="advance" @error="advance" />
                    <p v-if="slide.guest" class="absolute bottom-[4vh] left-[4vw] text-[3vh] font-semibold drop-shadow-lg">by {{ slide.guest }}</p>
                </div>
                <div v-else class="absolute inset-0 grid place-content-center text-center">
                    <h1 class="text-[11vh] font-bold text-gold">{{ party.name }}</h1>
                    <p class="text-[4vh] text-white/80">Scan the code and share the first photo</p>
                </div>
            </Transition>
            <p v-if="left > 60 && left <= 300" class="absolute right-[3vw] top-[4vh] rounded-3xl bg-night/75 px-[2.5vw] py-[1vh] text-[9vh] font-bold tabular-nums text-gold">{{ clock }}</p>
            <div class="absolute bottom-[4vh] right-[3vw] rounded-2xl bg-white p-[1.4vh] text-center text-[2vh] font-semibold text-night">
                <img :src="qr" alt="QR code to join" class="size-[18vh]">Add photos &amp; music
            </div>
        </template>
        <div v-else-if="phase === 'final'" class="grid h-full place-content-center text-[60vh] font-bold leading-none tabular-nums" :class="seconds <= 10 ? 'text-gold' : 'text-white'">{{ seconds }}</div>
        <template v-else>
            <canvas ref="canvas" class="absolute inset-0 size-full" />
            <div class="absolute inset-0 grid place-content-center text-center font-bold drop-shadow-2xl">
                <p class="text-[10vh]">Happy New Year</p>
                <p class="text-[32vh] leading-none text-gold">{{ year }}</p>
            </div>
        </template>
    </main>
</template>
