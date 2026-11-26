export const sizeOptions = [
    { value: '1024x1024', label: 'Square (1024 × 1024)' },
    { value: '1536x1024', label: 'Landscape (1536 × 1024)' },
    { value: '1024x1536', label: 'Portrait (1024 × 1536)' },
] as const;

// Demo snapshot of Pixelforge pricing. Live pricing will come from the backend.
export const qualityPricing = {
    low: {
        label: 'Low',
        outputTokens: {
            '1024x1024': 280,
            '1536x1024': 420,
            '1024x1536': 420,
        },
        minReasoningTokens: 0,
        maxReasoningTokens: 500,
    },
    medium: {
        label: 'Medium',
        outputTokens: {
            '1024x1024': 1100,
            '1536x1024': 1650,
            '1024x1536': 1650,
        },
        minReasoningTokens: 200,
        maxReasoningTokens: 2000,
    },
    high: {
        label: 'High',
        outputTokens: {
            '1024x1024': 4300,
            '1536x1024': 6450,
            '1024x1536': 6450,
        },
        minReasoningTokens: 1000,
        maxReasoningTokens: 8000,
    },
} as const;
const rateNanodollars = {
    text: 5000,
    image: 10000,
    output: 40000,
    reasoning: 12500,
};
const customerPriceMultiplier = 1.25;
const usd = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 4,
    maximumFractionDigits: 6,
});
const tokensPerReferenceImage = 765;

export function estimateGenerationCost(
    size: (typeof sizeOptions)[number]['value'],
    quality: keyof typeof qualityPricing,
    promptLength: number,
    referenceCount: number,
) {
    const pricing = qualityPricing[quality];
    const outputTokens = pricing.outputTokens[size];
    const imageTokens = referenceCount * tokensPerReferenceImage;
    const fixedCost =
        outputTokens * rateNanodollars.output +
        imageTokens * rateNanodollars.image;

    const textTokens = Math.ceil(promptLength / 4);
    const minTextTokens = Math.floor((textTokens * 85) / 100);
    const maxTextTokens = Math.ceil((textTokens * 115) / 100);

    const minimum =
        fixedCost + variableCost(minTextTokens, pricing.minReasoningTokens);
    const maximum =
        fixedCost + variableCost(maxTextTokens, pricing.maxReasoningTokens);

    const minimumCustomerPrice = minimum * customerPriceMultiplier;
    const maximumCustomerPrice = maximum * customerPriceMultiplier;

    return `${formatCost(minimumCustomerPrice)}–${formatCost(maximumCustomerPrice)} USD`;
}

function variableCost(textTokens: number, reasoningTokens: number) {
    return (
        textTokens * rateNanodollars.text +
        reasoningTokens * rateNanodollars.reasoning
    );
}

function formatCost(nanodollars: number) {
    return usd.format(nanodollars / 1_000_000_000);
}
