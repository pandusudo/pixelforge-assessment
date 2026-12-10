export const filters = ['All', 'Cinematic', 'Editorial', 'Stylized'] as const;

export type GalleryFilter = (typeof filters)[number];

export const artwork = [
    [
        'misty-cabin',
        'Misty Cabin',
        'Cinematic',
        'A warmly lit cabin in a misty pine forest at dusk, cinematic photography.',
    ],
    [
        'after-dark',
        'After Dark',
        'Cinematic',
        'A futuristic observatory on a mountain ridge beneath a star-studded violet sky.',
    ],
    [
        'soft-objects',
        'Soft Objects',
        'Stylized',
        'Sculptural lilac vessels on a plum plinth, with hard studio light and playful silhouettes.',
    ],
    [
        'rain-city',
        'Violet Hour',
        'Cinematic',
        'A neon violet city street after rain, with an umbrella and reflections on the asphalt.',
    ],
    [
        'violet-portrait',
        'Silver Lining',
        'Editorial',
        'A fashion portrait with lilac makeup, sculptural silver earrings, and violet gel lighting.',
    ],
    [
        'glass-perfume',
        'Glass Garden',
        'Editorial',
        'An unlabeled violet perfume bottle on reflective glass, photographed with luxury studio lighting.',
    ],
    [
        'orbit-sneaker',
        'Low Gravity',
        'Editorial',
        'A cream and lilac sneaker floating above a cobalt studio set.',
    ],
    [
        'soft-clay',
        'Soft Clay',
        'Stylized',
        'Three sculptural lilac vessels on a plum plinth, rendered as tactile stop-motion clay.',
    ],
    [
        'graphic-print',
        'Graphic Print',
        'Stylized',
        'A risograph illustration of three sculptural vessels on a plum plinth in violet and hot pink ink.',
    ],
].map(([id, title, category, prompt]) => ({
    id,
    title,
    category,
    prompt,
    image: `/demo/${id}.webp`,
}));
