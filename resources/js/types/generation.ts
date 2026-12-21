export type GenerationResult = {
    id: number;
    prompt: string;
    date: string;
    status:
        | 'Sending'
        | 'Review'
        | 'Queued'
        | 'Processing'
        | 'Succeeded'
        | 'Failed';
    delayed: boolean;
    imageUrl: string | null;
    imagePending: boolean;
    errorMessage: string | null;
    estimate: { minimum: string; maximum: string } | null;
    actualCost: string | null;
};

export function isGenerationActive(generation: GenerationResult | null) {
    return (
        generation?.status === 'Sending' ||
        generation?.status === 'Queued' ||
        generation?.status === 'Processing'
    );
}

export function needsGenerationRefresh(generation: GenerationResult) {
    return (
        isGenerationActive(generation) ||
        (generation.status === 'Succeeded' &&
            (generation.imagePending || generation.actualCost === null))
    );
}
