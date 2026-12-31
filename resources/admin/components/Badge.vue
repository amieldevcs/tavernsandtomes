<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'gold' | 'green' | 'blue' | 'purple' | 'orange' | 'red' | 'plain' }>(), { tone: 'plain' });

// Written out in full: Tailwind only finds class names that are in the source.
const tones = {
    gold: 'border-gold/60 bg-gold/15 text-shine',
    green: 'border-green/50 bg-green/10 text-green',
    blue: 'border-blue/50 bg-blue/10 text-blue',
    purple: 'border-purple/50 bg-purple/10 text-purple',
    orange: 'border-orange/50 bg-orange/10 text-orange',
    red: 'border-red/60 bg-red/15 text-[#ff9d92]',
    plain: 'border-almond bg-leather/50 text-parchment',
};
</script>

<template>
    <span class="inline-block rounded border px-1.5 py-0.5 text-xs font-semibold whitespace-nowrap" :class="tones[tone]"><slot /></span>
</template>
