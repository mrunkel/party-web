<script setup>
import { useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch } from 'vue';
import { api, pollState } from '../lib/api';

const props = defineProps({ isHost: Boolean, state: Object });
const form = useForm({ pin: '' });
const party = ref(props.state);
const error = ref('');
let stop;

watch(() => props.isHost, (host) => {
    if (!host || stop) return;
    party.value = props.state;
    stop = pollState((s) => (party.value = s), 3000);
}, { immediate: true });
onBeforeUnmount(() => stop?.());

async function act(url, question) {
    if (question && !confirm(question)) return;
    error.value = '';
    try {
        party.value = await api('DELETE', url);
    } catch (e) {
        error.value = e.message;
    }
}
</script>

<template>
    <main class="mx-auto max-w-2xl px-4 pb-16 pt-6">
        <h1 class="text-3xl font-bold text-gold">Host controls</h1>

        <form v-if="!isHost" class="mt-6 max-w-sm space-y-3" @submit.prevent="form.post('/host')">
            <label class="block">
                <span class="mb-1 block text-white/80">Host PIN</span>
                <input v-model="form.pin" class="field" type="password" inputmode="numeric" autocomplete="off" required>
            </label>
            <p v-if="form.errors.pin" class="text-red-300" role="alert">{{ form.errors.pin }}</p>
            <button class="btn-gold w-full" :disabled="form.processing">Unlock</button>
        </form>

        <template v-else-if="party">
            <p v-if="error" class="mt-3 text-red-300" role="alert">{{ error }}</p>
            <h2 class="mb-2 mt-6 text-xl font-semibold">Music</h2>
            <p v-if="!party.songs.length" class="text-white/75">The queue is empty.</p>
            <ol class="divide-y divide-white/10">
                <li v-for="s in party.songs" :key="s.id" class="flex items-center gap-3 py-2">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ s.title }}</p>
                        <p class="truncate text-sm text-white/75">{{ s.artist }}<template v-if="s.guest"> · {{ s.guest }}</template></p>
                    </div>
                    <button class="btn-plain" @click="act(`/host/songs/${s.id}`)">{{ s.status === 'playing' ? 'Skip' : 'Remove' }}</button>
                </li>
            </ol>

            <h2 class="mb-2 mt-8 text-xl font-semibold">Photos</h2>
            <p class="mb-3 text-white/75">Tap one to take it off the TV, the gallery and the ZIP.</p>
            <div class="grid grid-cols-3 gap-1.5 sm:grid-cols-4">
                <button v-for="m in party.media" :key="m.id" class="aspect-square overflow-hidden rounded-lg bg-panel" :aria-label="`Hide ${m.type} ${m.id}`" @click="act(`/host/media/${m.id}`, 'Hide this from the party?')">
                    <img v-if="m.type === 'photo'" :src="m.thumb" alt="" loading="lazy" class="size-full object-cover">
                    <video v-else :src="`${m.url}#t=0.1`" preload="metadata" muted playsinline class="size-full object-cover" />
                </button>
            </div>
            <a href="/" class="btn-gold mt-8 w-full">Open the guest page</a>
            <a href="/display" class="btn-plain mt-3 w-full">Open the backup TV screen</a>
        </template>
    </main>
</template>
