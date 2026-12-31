<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { api, pollState } from '../lib/api';
import { uploadFile } from '../lib/upload';

const props = defineProps({ state: Object, maxUploadMb: Number });

const party = ref(props.state);
const tab = ref('photos');
const guest = ref(localStorage.getItem('guest') ?? '');
watch(guest, (name) => localStorage.setItem('guest', name));

const uploads = ref([]);
const waiting = computed(() => uploads.value.filter((u) => u.status === 'waiting' || u.status === 'sending').length);
let sending = false;

function pick(event) {
    for (const file of event.target.files) {
        uploads.value.push({ key: Math.random(), file, name: file.name, progress: 0, status: 'waiting', error: '' });
    }
    event.target.value = '';
    send();
}

async function send() {
    if (sending) return;
    sending = true;
    for (;;) {
        // Declared per pass: the cleanup timer below must remember its own item.
        const item = uploads.value.find((u) => u.status === 'waiting');
        if (!item) break;
        item.status = 'sending';
        try {
            const media = await uploadFile(item.file, guest.value.trim(), props.maxUploadMb, (p) => (item.progress = p));
            if (!party.value.media.some((m) => m.id === media.id)) party.value.media.unshift(media);
            item.status = 'done';
            setTimeout(() => (uploads.value = uploads.value.filter((u) => u.key !== item.key)), 2500);
        } catch (error) {
            item.status = 'failed';
            item.error = error.message;
        }
    }
    sending = false;
}

function retry(item) {
    Object.assign(item, { status: 'waiting', progress: 0, error: '' });
    send();
}

const viewer = ref(null);
const open = ref(null);
function show(item) {
    open.value = item;
    viewer.value.showModal();
}

const saving = ref(false);
/** The share sheet is the only way to put a picture straight into an iPhone's photo library. */
async function save(item) {
    const name = item.original.split('/').pop();
    if (matchMedia('(pointer: coarse)').matches && navigator.canShare) {
        saving.value = true;
        try {
            const blob = await (await fetch(item.original)).blob();
            const file = new File([blob], name, { type: blob.type });
            if (navigator.canShare({ files: [file] })) {
                await navigator.share({ files: [file] });
                return;
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
        } finally {
            saving.value = false;
        }
    }
    const link = Object.assign(document.createElement('a'), { href: item.original, download: name });
    link.click();
}

const term = ref('');
const results = ref([]);
const albums = ref([]);
const album = ref(null);
const tracks = ref([]);
const shown = computed(() => (album.value ? tracks.value : results.value));
const searching = ref(false);
const searched = ref('');
const songMessage = ref('');
const adding = ref(null);
let debounce;
let searchRun = 0;
watch(term, () => {
    clearTimeout(debounce);
    debounce = setTimeout(search, 600);
});

async function search() {
    clearTimeout(debounce);
    const q = term.value.trim();
    const run = ++searchRun;
    songMessage.value = '';
    album.value = null;
    if (q.length < 2) {
        results.value = [];
        albums.value = [];
        searched.value = '';
        searching.value = false;
        return;
    }
    searching.value = true;
    try {
        const found = await api('GET', `/songs/search?q=${encodeURIComponent(q)}`);
        if (run !== searchRun) return;
        results.value = found.songs;
        albums.value = found.albums;
        searched.value = q;
    } catch (error) {
        if (run === searchRun) songMessage.value = error.message;
    } finally {
        if (run === searchRun) searching.value = false;
    }
}

async function openAlbum(item) {
    const run = ++searchRun;
    songMessage.value = '';
    searching.value = true;
    try {
        const found = await api('GET', `/albums/${item.id}`);
        if (run !== searchRun) return;
        tracks.value = found;
        album.value = item;
    } catch (error) {
        if (run === searchRun) songMessage.value = error.message;
    } finally {
        if (run === searchRun) searching.value = false;
    }
}

async function add(song) {
    adding.value = song.appleId;
    songMessage.value = '';
    try {
        party.value.songs = await api('POST', '/songs', { appleId: song.appleId, guest: guest.value.trim() || null });
        songMessage.value = `Added “${song.title}”.`;
    } catch (error) {
        songMessage.value = error.message;
    } finally {
        adding.value = null;
    }
}

const queuedIds = computed(() => new Set(party.value.songs.map((s) => s.appleId)));

let stop;
const warn = (event) => waiting.value && event.preventDefault();
onMounted(() => {
    stop = pollState((s) => (party.value = s));
    addEventListener('beforeunload', warn);
});
onBeforeUnmount(() => {
    stop();
    removeEventListener('beforeunload', warn);
});
</script>

<template>
    <main class="mx-auto max-w-2xl px-4 pb-16 pt-6">
        <h1 class="text-3xl font-bold text-gold">{{ party.name }}</h1>

        <label class="mt-5 block">
            <span class="mb-1 block text-sm text-white/75">Your name (optional)</span>
            <input v-model="guest" class="field" maxlength="40" autocomplete="given-name" placeholder="Shown with your photos and songs">
        </label>

        <nav class="mt-5 grid grid-cols-2 gap-1 rounded-2xl bg-panel p-1">
            <button v-for="t in ['photos', 'music']" :key="t" :aria-pressed="tab === t" class="min-h-11 rounded-xl font-semibold capitalize" :class="tab === t ? 'bg-gold text-night' : 'text-white'" @click="tab = t">{{ t }}</button>
        </nav>

        <section v-show="tab === 'photos'" class="mt-5">
            <label class="btn-gold min-h-16 w-full cursor-pointer text-lg focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-white">
                Add photos or videos
                <input type="file" class="sr-only" multiple accept="image/*,video/mp4,video/quicktime" @change="pick">
            </label>

            <ul v-if="uploads.length" class="mt-4 space-y-2" aria-live="polite">
                <li v-for="u in uploads" :key="u.key" class="rounded-xl bg-panel p-3">
                    <div class="flex items-center justify-between gap-3">
                        <span class="truncate">{{ u.name }}</span>
                        <button v-if="u.status === 'failed'" class="min-h-11 px-2 font-semibold text-gold" @click="retry(u)">Try again</button>
                        <span v-else class="shrink-0 text-sm text-white/75">{{ u.status === 'done' ? 'On its way to the TV' : u.status === 'waiting' ? 'Waiting' : `${Math.round(u.progress * 100)}%` }}</span>
                    </div>
                    <p v-if="u.error" class="text-sm text-red-300">{{ u.error }}</p>
                    <div v-else class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/15"><div class="h-full rounded-full bg-gold transition-[width]" :style="{ width: `${u.progress * 100}%` }" /></div>
                </li>
            </ul>
            <p v-if="waiting" class="mt-2 text-sm text-white/75">Keep this page open until your uploads finish.</p>

            <div class="mb-3 mt-7 flex items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ party.media.length }} {{ party.media.length === 1 ? 'memory' : 'memories' }}</h2>
                <a v-if="party.media.length" href="/photos.zip" download class="btn-plain">Download all</a>
            </div>
            <p v-if="!party.media.length" class="rounded-2xl bg-panel p-6 text-white/80">Nothing here yet. Yours could be the first on the TV.</p>
            <div class="grid grid-cols-3 gap-1.5 sm:grid-cols-4">
                <button v-for="m in party.media" :key="m.id" class="relative aspect-square overflow-hidden rounded-lg bg-panel" :aria-label="`Open ${m.type}${m.guest ? ' by ' + m.guest : ''}`" @click="show(m)">
                    <img v-if="m.type === 'photo'" :src="m.thumb" alt="" loading="lazy" class="size-full object-cover">
                    <template v-else>
                        <video :src="`${m.url}#t=0.1`" preload="metadata" muted playsinline class="size-full object-cover" />
                        <span class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 text-xs">Video</span>
                    </template>
                </button>
            </div>
        </section>

        <section v-show="tab === 'music'" class="mt-5">
            <form role="search" @submit.prevent="search">
                <input v-model="term" type="search" class="field" aria-label="Search for a song" placeholder="Search for a song or artist" enterkeyhint="search">
            </form>
            <p class="mt-2 min-h-6 text-sm text-gold" role="status">{{ searching ? 'Searching…' : songMessage }}</p>

            <div v-if="album" class="mb-2 flex items-center gap-3">
                <img :src="album.artwork" alt="" class="size-16 rounded-md bg-panel">
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-lg font-semibold">{{ album.title }}</h2>
                    <p class="truncate text-sm text-white/75">{{ album.artist }}</p>
                </div>
                <button class="btn-plain min-h-11 px-4" @click="album = null">Back</button>
            </div>
            <template v-else-if="albums.length">
                <h2 class="mb-2 text-xl font-semibold">Albums</h2>
                <ul class="-mx-4 flex gap-3 overflow-x-auto px-4 pb-3">
                    <li v-for="a in albums" :key="a.id" class="w-28 shrink-0">
                        <button class="w-full rounded-lg text-left" @click="openAlbum(a)">
                            <img :src="a.artwork" alt="" loading="lazy" class="size-28 rounded-lg bg-panel">
                            <span class="mt-1 block truncate text-sm font-semibold">{{ a.title }}</span>
                            <span class="block truncate text-xs text-white/75">{{ a.artist }}<template v-if="a.year"> · {{ a.year }}</template></span>
                        </button>
                    </li>
                </ul>
                <h2 v-if="results.length" class="mt-2 text-xl font-semibold">Songs</h2>
            </template>

            <ul v-if="shown.length" class="divide-y divide-white/10">
                <li v-for="s in shown" :key="s.appleId" class="flex items-center gap-3 py-2">
                    <img :src="s.artwork" alt="" loading="lazy" class="size-12 rounded-md bg-panel">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ s.title }}</p>
                        <p class="truncate text-sm text-white/75">{{ s.artist }}</p>
                    </div>
                    <button class="btn-plain min-h-11 px-4" :disabled="queuedIds.has(s.appleId) || adding === s.appleId" :aria-label="`Add ${s.title}`" @click="add(s)">{{ queuedIds.has(s.appleId) ? 'Queued' : 'Add' }}</button>
                </li>
            </ul>
            <p v-else-if="searched && !searching && !albums.length" class="text-white/75">No songs found for “{{ searched }}”.</p>

            <h2 class="mb-2 mt-7 text-xl font-semibold">Coming up</h2>
            <p v-if="!party.songs.length" class="rounded-2xl bg-panel p-6 text-white/80">The queue is empty. Pick the next song.</p>
            <ol class="divide-y divide-white/10">
                <li v-for="s in party.songs" :key="s.id" class="flex items-center gap-3 py-2">
                    <img :src="s.artwork" alt="" class="size-12 rounded-md bg-panel">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ s.title }}</p>
                        <p class="truncate text-sm text-white/75">{{ s.artist }}<template v-if="s.guest"> · picked by {{ s.guest }}</template></p>
                    </div>
                    <span v-if="s.status === 'playing'" class="text-sm font-semibold text-gold">Playing</span>
                </li>
            </ol>
        </section>

        <dialog ref="viewer" class="m-auto max-h-dvh w-full max-w-3xl bg-transparent p-3 text-white backdrop:bg-black/90" @close="open = null" @click.self="viewer.close()">
            <template v-if="open">
                <img v-if="open.type === 'photo'" :src="open.url" :alt="open.guest ? `Photo by ${open.guest}` : 'Party photo'" class="mx-auto max-h-[78dvh] rounded-xl">
                <video v-else :src="open.url" controls autoplay playsinline class="mx-auto max-h-[78dvh] rounded-xl" />
                <div class="mt-3 flex items-center gap-2">
                    <span class="flex-1 truncate">{{ open.guest ? `by ${open.guest}` : '' }}</span>
                    <button class="btn-gold" :disabled="saving" @click="save(open)">{{ saving ? 'Getting it…' : 'Save' }}</button>
                    <button class="btn-plain" @click="viewer.close()">Close</button>
                </div>
            </template>
        </dialog>
    </main>
</template>
