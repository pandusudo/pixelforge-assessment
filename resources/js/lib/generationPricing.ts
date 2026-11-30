export const sizeOptions = [
    { value: '1024x1024', label: 'Square (1024 × 1024)' },
    { value: '1536x1024', label: 'Landscape (1536 × 1024)' },
    { value: '1024x1536', label: 'Portrait (1024 × 1536)' },
] as const;

export const qualityOptions = {
    low: 'Low',
    medium: 'Medium',
    high: 'High',
} as const;

export type Size = (typeof sizeOptions)[number]['value'];
export type Quality = keyof typeof qualityOptions;
export type Estimate = { minimum: number; maximum: number };

export type Pricing = {
    rates: {
        input_text_tokens: number;
        input_image_tokens: number;
        output_tokens: number;
        reasoning_tokens: number;
    };
    tokens: {
        characters_per_text_token: number;
        text_token_variance_ppm: number;
        per_reference_image: number;
        output: Record<Quality, Record<Size, number>>;
        reasoning: Record<Quality, { min: number; max: number }>;
    };
};

const usd = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 4,
    maximumFractionDigits: 6,
});

export function estimateGenerationCost(
    pricing: Pricing,
    size: Size,
    quality: Quality,
    promptLength: number,
    referenceCount: number,
): Estimate {
    const { tokens, rates } = pricing;
    const textTokens = Math.ceil(
        promptLength / tokens.characters_per_text_token,
    );
    const variance = tokens.text_token_variance_ppm;
    const minimumText = Math.floor(
        (textTokens * (1_000_000 - variance)) / 1_000_000,
    );
    const maximumText = Math.ceil(
        (textTokens * (1_000_000 + variance)) / 1_000_000,
    );
    const fixed =
        tokens.output[quality][size] * rates.output_tokens +
        referenceCount * tokens.per_reference_image * rates.input_image_tokens;
    const reasoning = tokens.reasoning[quality];

    return {
        minimum: markedUpMicrodollars(
            fixed +
                minimumText * rates.input_text_tokens +
                reasoning.min * rates.reasoning_tokens,
        ),
        maximum: markedUpMicrodollars(
            fixed +
                maximumText * rates.input_text_tokens +
                reasoning.max * rates.reasoning_tokens,
        ),
    };
}

export function formatEstimate({ minimum, maximum }: Estimate) {
    return `${usd.format(minimum / 1_000_000)}–${usd.format(maximum / 1_000_000)} USD`;
}

function markedUpMicrodollars(nanodollars: number) {
    return Math.floor((nanodollars * 5 + 2000) / 4000);
}
