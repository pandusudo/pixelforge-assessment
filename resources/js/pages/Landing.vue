<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Dices, Image, Link2, SlidersHorizontal, Sparkles } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { artwork, filters, type GalleryFilter } from '@/lib/landing-gallery';
import { generate, login, register } from '@/routes';

const props = defineProps<{ canRegister: boolean }>();
const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth.user));
const start = computed(() => {
    if (signedIn.value) return generate();

    return props.canRegister ? register() : login();
});
const filter = ref<GalleryFilter>('All');
const visibleArtwork = computed(() =>
    artwork.filter(
        (item) => filter.value === 'All' || item.category === filter.value,
    ),
);
const active = ref<(typeof artwork)[number]>();
const dialogOpen = ref(false);
let opener: HTMLElement | null = null;

function openArtwork(item: (typeof artwork)[number], event: MouseEvent) {
    opener = event.currentTarget as HTMLElement;
    active.value = item;
    galleryFeedback.value = '';
    dialogOpen.value = true;
}

function surprise(event: MouseEvent) {
    const others = visibleArtwork.value.filter(
        (item) => item.id !== active.value?.id,
    );
    const choices = others.length ? others : visibleArtwork.value;
    openArtwork(choices[Math.floor(Math.random() * choices.length)], event);
}

function restoreFocus(event: Event) {
    event.preventDefault();
    opener?.focus();
    opener = null;
}

const looks = [
    { label: 'Studio Photo', item: artwork[2] },
    { label: 'Soft Clay', item: artwork[7] },
    { label: 'Graphic Print', item: artwork[8] },
];
const selectedLook = ref(0);
const look = computed(() => looks[selectedLook.value].item);
const galleryFeedback = ref('');
const playgroundFeedback = ref('');

async function copyPrompt(prompt: string, target: 'gallery' | 'playground') {
    const feedback =
        target === 'gallery' ? galleryFeedback : playgroundFeedback;
    const current = () =>
        target === 'gallery' ? active.value?.prompt : look.value.prompt;
    try {
        await navigator.clipboard.writeText(prompt);
        if (current() === prompt) feedback.value = 'Copied';
    } catch {
        if (current() === prompt)
            feedback.value = 'Select the prompt text to copy it.';
    }
}

const studio = [
    {
        icon: Link2,
        title: 'Start with a reference',
        text: 'Add an image URL to guide the look of your next creation.',
        details: ['Reference image URL'],
    },
    {
        icon: SlidersHorizontal,
        title: 'Frame it your way',
        text: 'Set the aspect ratio and quality before you generate.',
        details: ['Square', 'Landscape', 'Portrait', 'Low · Medium · High'],
    },
    {
        icon: Image,
        title: 'Keep a good idea going',
        text: 'Find previous generations in History and reuse a prompt as your next starting point.',
        details: ['History', 'Reuse prompt'],
    },
];

const questions = [
    {
        question: 'Can I start with a reference image?',
        answer: 'Yes. In the studio, add up to four image URLs alongside your prompt.',
    },
    {
        question: 'How do I see how many credits an image will use?',
        answer: 'The studio shows an estimated cost when pricing is available. It updates as you change your prompt, references, size, or quality.',
    },
    {
        question: 'Where can I find my images?',
        answer: 'Recent generations appear in the studio. Open History to revisit previous generations and reuse their prompts.',
    },
];
</script>

<template>
    <Head title="AI Image Studio">
        <meta
            head-key="description"
            name="description"
            content="Explore creative directions and make AI images from prompts and references with Reimagine."
        />
    </Head>

    <div id="top">
        <header
            class="studio-container flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-4"
        >
            <a href="#top" class="inline-flex items-center gap-2.5 rounded-lg"
                ><AppLogo
            /></a>
            <nav
                aria-label="Main navigation"
                class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm font-medium sm:gap-x-7"
            >
                <a href="#explore" class="hover:text-primary">Explore</a>
                <a href="#playground" class="hover:text-primary">Playground</a>
                <Link
                    :href="signedIn ? start : login()"
                    class="hover:text-primary"
                    >{{ signedIn ? 'Open studio' : 'Log in' }}</Link
                >
            </nav>
        </header>

        <main>
            <div class="studio-container">
                <section
                    aria-labelledby="hero-title"
                    class="hero relative isolate grid items-center gap-9 overflow-hidden rounded-[2rem] bg-[#150d23] px-6 py-10 text-[#f5f0ff] sm:p-10 lg:min-h-[36rem] lg:grid-cols-[1fr_1.05fr] lg:p-14"
                >
                    <div>
                        <h1
                            id="hero-title"
                            class="max-w-[9em] text-[clamp(3rem,7vw,6.5rem)] leading-[0.9] font-semibold tracking-[-0.075em]"
                        >
                            Give your ideas a
                            <span class="text-[#ceb9ff]">new shape.</span>
                        </h1>
                        <p
                            class="mt-6 max-w-sm text-lg leading-relaxed text-[#e2d6f4]"
                        >
                            Turn a prompt or reference into an image you can
                            make your own.
                        </p>
                        <div class="mt-7 flex flex-wrap items-center gap-3">
                            <Button
                                as-child
                                size="lg"
                                class="bg-[#c9afff] text-[#170e2b] hover:bg-[#e1d2ff]"
                                ><Link :href="start"
                                    ><Sparkles aria-hidden="true" /> Start
                                    creating</Link
                                ></Button
                            >
                            <Button
                                as-child
                                size="lg"
                                variant="outline"
                                class="border-white/30 bg-[#1d122e] text-white hover:bg-[#392652] hover:text-white"
                                ><a href="#explore">Explore gallery</a></Button
                            >
                        </div>
                    </div>
                    <div
                        class="grid grid-cols-3 gap-2 sm:gap-3 lg:grid-cols-[1.25fr_1fr] lg:grid-rows-2"
                    >
                        <img
                            v-for="(item, index) in [
                                artwork[1],
                                artwork[4],
                                artwork[2],
                            ]"
                            :key="item.id"
                            :src="item.image"
                            :alt="item.prompt"
                            width="960"
                            height="540"
                            :fetchpriority="index === 0 ? 'high' : 'auto'"
                            class="aspect-square h-full w-full rounded-xl border border-white/20 object-cover sm:rounded-2xl lg:aspect-auto"
                            :class="
                                index === 0 ? 'lg:row-span-2' : 'lg:max-h-48'
                            "
                        />
                    </div>
                </section>
            </div>

            <section
                id="explore"
                class="studio-container scroll-mt-6 py-14 sm:py-20"
                aria-labelledby="explore-title"
            >
                <div
                    class="mb-6 flex flex-wrap items-end justify-between gap-5"
                >
                    <h2 id="explore-title" class="studio-title">
                        Find your next idea.
                    </h2>
                    <Button type="button" variant="outline" @click="surprise"
                        ><Dices aria-hidden="true" /> Surprise me</Button
                    >
                </div>
                <div
                    class="mb-5 flex flex-wrap gap-2"
                    role="group"
                    aria-label="Filter artwork"
                >
                    <Button
                        v-for="category in filters"
                        :key="category"
                        type="button"
                        :variant="filter === category ? 'default' : 'outline'"
                        :aria-pressed="filter === category"
                        @click="filter = category"
                        >{{ category }}</Button
                    >
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:gap-4">
                    <button
                        v-for="(item, index) in visibleArtwork"
                        :key="item.id"
                        type="button"
                        class="group relative isolate aspect-[4/3] overflow-hidden rounded-2xl border bg-card text-left text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        :class="
                            filter === 'All' && index < 2
                                ? 'lg:col-span-6 lg:aspect-[2/1]'
                                : filter === 'All' && index >= 5
                                  ? 'lg:col-span-3'
                                  : 'lg:col-span-4'
                        "
                        @click="openArtwork(item, $event)"
                    >
                        <img
                            :src="item.image"
                            alt=""
                            width="960"
                            height="540"
                            loading="lazy"
                            class="absolute inset-0 -z-20 size-full object-cover motion-safe:transition-transform motion-safe:duration-300 motion-safe:group-hover:scale-105"
                        />
                        <span
                            class="absolute inset-0 -z-10 bg-linear-to-t from-black/90 via-black/15 to-transparent"
                        ></span>
                        <span
                            class="absolute inset-x-0 bottom-0 flex items-end justify-between gap-3 p-4"
                        >
                            <span class="text-lg font-semibold">{{
                                item.title
                            }}</span>
                            <span
                                class="rounded-full bg-black/70 px-2.5 py-1 text-sm"
                                >{{ item.category }}</span
                            >
                        </span>
                    </button>
                </div>
                <Dialog v-model:open="dialogOpen">
                    <DialogContent
                        class="max-h-[90dvh] overflow-y-auto sm:max-w-2xl"
                        @close-auto-focus="restoreFocus"
                    >
                        <template v-if="active">
                            <DialogTitle>{{ active.title }}</DialogTitle>
                            <DialogDescription
                                >{{ active.category }} · Example
                                prompt</DialogDescription
                            >
                            <img
                                :src="active.image"
                                :alt="active.prompt"
                                width="960"
                                height="540"
                                class="aspect-video w-full rounded-xl object-cover"
                            />
                            <p class="select-text">{{ active.prompt }}</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="
                                        copyPrompt(active.prompt, 'gallery')
                                    "
                                    >Copy prompt</Button
                                >
                                <p
                                    role="status"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ galleryFeedback }}
                                </p>
                            </div>
                        </template>
                    </DialogContent>
                </Dialog>
            </section>

            <section
                id="playground"
                class="scroll-mt-6 border-y bg-accent/45 py-12 sm:py-16"
                aria-labelledby="playground-title"
            >
                <div
                    class="studio-container grid items-center gap-7 lg:grid-cols-[0.8fr_1.2fr] lg:gap-12"
                >
                    <div>
                        <h2 id="playground-title" class="studio-title">
                            One idea, three looks.
                        </h2>
                        <p class="mt-4 text-lg text-muted-foreground">
                            See what happens when you change the style of the
                            same scene.
                        </p>
                        <div
                            class="mt-5 flex flex-wrap gap-2"
                            role="group"
                            aria-label="Example styles"
                        >
                            <Button
                                v-for="(style, index) in looks"
                                :key="style.label"
                                type="button"
                                :variant="
                                    selectedLook === index
                                        ? 'default'
                                        : 'outline'
                                "
                                :aria-pressed="selectedLook === index"
                                @click="
                                    selectedLook = index;
                                    playgroundFeedback = '';
                                "
                                >{{ style.label }}</Button
                            >
                        </div>
                        <p
                            class="mt-5 leading-relaxed select-text"
                            aria-live="polite"
                        >
                            {{ look.prompt }}
                        </p>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                @click="copyPrompt(look.prompt, 'playground')"
                                >Copy prompt</Button
                            >
                            <p
                                role="status"
                                class="text-sm text-muted-foreground"
                            >
                                {{ playgroundFeedback }}
                            </p>
                        </div>
                    </div>
                    <img
                        :key="look.id"
                        :src="look.image"
                        :alt="look.prompt"
                        width="960"
                        height="540"
                        loading="lazy"
                        class="aspect-video w-full rounded-3xl border object-cover motion-safe:animate-in motion-safe:fade-in"
                    />
                </div>
            </section>

            <section
                class="studio-container py-14 sm:py-20"
                aria-labelledby="studio-title"
            >
                <h2 id="studio-title" class="studio-title">
                    Inside the studio.
                </h2>
                <div class="mt-6 grid gap-3 lg:grid-cols-2">
                    <article
                        v-for="(feature, index) in studio"
                        :key="feature.title"
                        class="studio-panel flex flex-col justify-center p-6 sm:p-8"
                        :class="
                            index === 0 ? 'overflow-hidden lg:row-span-2' : ''
                        "
                    >
                        <img
                            v-if="index === 0"
                            :src="artwork[5].image"
                            :alt="artwork[5].prompt"
                            width="960"
                            height="540"
                            loading="lazy"
                            class="mb-6 aspect-[2/1] w-full rounded-xl object-cover"
                        />
                        <component
                            :is="feature.icon"
                            class="mb-3 size-5 text-primary"
                            aria-hidden="true"
                        />
                        <h3 class="text-2xl font-semibold tracking-tight">
                            {{ feature.title }}
                        </h3>
                        <p class="mt-2 text-muted-foreground">
                            {{ feature.text }}
                        </p>
                        <ul class="mt-4 flex flex-wrap gap-2">
                            <li
                                v-for="detail in feature.details"
                                :key="detail"
                                class="rounded-lg bg-accent px-3 py-1.5 text-sm text-accent-foreground"
                            >
                                {{ detail }}
                            </li>
                        </ul>
                    </article>
                </div>
            </section>

            <section
                class="studio-container pb-14 sm:pb-20"
                aria-labelledby="workflow-title"
            >
                <div class="rounded-3xl border bg-card p-6 sm:p-9">
                    <h2 id="workflow-title" class="studio-title">
                        From thought to image.
                    </h2>
                    <ol
                        class="mt-6 grid overflow-hidden rounded-2xl border bg-border md:grid-cols-3 md:gap-px"
                    >
                        <li class="bg-card p-5">
                            <h3 class="font-semibold text-primary">Write</h3>
                            <p class="mt-2 text-lg">
                                A cabin in a misty forest at dusk.
                            </p>
                        </li>
                        <li class="border-y bg-card p-5 md:border-0">
                            <h3 class="font-semibold text-primary">
                                Set the scene
                            </h3>
                            <p class="mt-2 text-lg">
                                Landscape · Medium quality
                            </p>
                        </li>
                        <li
                            class="relative min-h-36 overflow-hidden bg-[#150d23] p-5 text-white"
                        >
                            <img
                                :src="artwork[0].image"
                                alt="A warmly lit cabin in the forest"
                                width="960"
                                height="540"
                                loading="lazy"
                                class="absolute inset-0 size-full object-cover"
                            />
                            <h3
                                class="relative inline-block rounded-md bg-black/75 px-2 py-1 font-semibold"
                            >
                                Generate
                            </h3>
                        </li>
                    </ol>
                </div>
            </section>

            <section
                class="studio-container pb-14 sm:pb-20"
                aria-labelledby="faq-title"
            >
                <div
                    class="grid gap-6 border-t pt-9 lg:grid-cols-[0.7fr_1.3fr]"
                >
                    <h2 id="faq-title" class="studio-title">
                        A few good questions.
                    </h2>
                    <div class="divide-y border-y">
                        <details
                            v-for="item in questions"
                            :key="item.question"
                            class="py-4"
                        >
                            <summary class="cursor-pointer font-semibold">
                                {{ item.question }}
                            </summary>
                            <p
                                class="mt-2 leading-relaxed text-muted-foreground"
                            >
                                {{ item.answer }}
                            </p>
                        </details>
                    </div>
                </div>
            </section>

            <section
                class="studio-container pb-12"
                aria-labelledby="start-title"
            >
                <div
                    class="hero grid items-center gap-6 overflow-hidden rounded-3xl bg-[#150d23] p-6 text-[#f5f0ff] sm:p-10 lg:grid-cols-2"
                >
                    <div>
                        <h2 id="start-title" class="studio-title">
                            What will you imagine?
                        </h2>
                        <Button
                            as-child
                            size="lg"
                            class="mt-6 bg-[#c9afff] text-[#170e2b] hover:bg-[#e1d2ff]"
                            ><Link :href="start">Start creating</Link></Button
                        >
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <img
                            v-for="item in [artwork[6], artwork[3], artwork[8]]"
                            :key="item.id"
                            :src="item.image"
                            alt=""
                            width="960"
                            height="540"
                            loading="lazy"
                            class="aspect-square w-full rounded-xl border border-white/20 object-cover"
                        />
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t">
            <div
                class="studio-container flex flex-wrap items-center justify-between gap-4 py-5"
            >
                <a
                    href="#top"
                    class="inline-flex items-center gap-2.5 rounded-lg"
                    ><AppLogo
                /></a>
                <nav
                    aria-label="Footer navigation"
                    class="flex flex-wrap gap-4 text-sm font-medium"
                >
                    <a href="#explore" class="hover:text-primary">Gallery</a>
                    <a href="#playground" class="hover:text-primary"
                        >Playground</a
                    >
                    <Link
                        :href="signedIn ? start : login()"
                        class="hover:text-primary"
                        >{{ signedIn ? 'Open studio' : 'Log in' }}</Link
                    >
                </nav>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.hero {
    background-image:
        linear-gradient(100deg, #150d23 28%, #25123591),
        url('/brand/violet-ribbon.webp');
    background-position:
        center,
        right center;
    background-size: cover;
}
</style>
