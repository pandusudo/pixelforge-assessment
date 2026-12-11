<script setup lang="ts">
import { Download, LoaderCircle } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { download } from '@/routes/generations';

const props = defineProps<{
    generationId: number;
    onboardingTarget?: string;
}>();
const downloading = ref(false);
const error = ref('');

async function downloadImage() {
    if (downloading.value) return;

    const id = props.generationId;
    downloading.value = true;
    error.value = '';

    try {
        const response = await fetch(download.url(id), {
            headers: { Accept: 'application/json, image/png' },
        });

        if (response.status === 410) {
            error.value = 'This image is unavailable or has expired.';
            return;
        }

        if (
            !response.ok ||
            response.headers.get('Content-Type') !== 'image/png'
        ) {
            throw new Error('Image download failed');
        }

        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = `reimagine-${id}.png`;
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1_000);
    } catch {
        error.value = 'Could not download this image. Please try again.';
    } finally {
        downloading.value = false;
    }
}
</script>

<template>
    <div class="min-w-0">
        <Button
            type="button"
            :data-onboarding-target="onboardingTarget"
            variant="outline"
            size="sm"
            :disabled="downloading"
            @click="downloadImage"
        >
            <LoaderCircle
                v-if="downloading"
                aria-hidden="true"
                class="motion-safe:animate-spin"
            />
            <Download v-else aria-hidden="true" />
            {{ downloading ? 'Downloading…' : 'Download image' }}
        </Button>
        <p v-if="error" role="alert" class="mt-2 text-sm text-destructive">
            {{ error }}
        </p>
    </div>
</template>
