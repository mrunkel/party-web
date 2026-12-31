<script setup>
defineProps({ name: String });
</script>

<template>
    <main class="mx-auto flex min-h-dvh max-w-md flex-col justify-center gap-4 p-8 text-center">
        <h1 class="text-4xl font-bold text-gold">{{ name }}</h1>
        <p class="text-lg text-white/80">This party is private. To get in, open the link from the QR code on the TV.</p>
        <a href="/host" class="btn-plain mt-4">I'm the host</a>
    </main>
</template>
