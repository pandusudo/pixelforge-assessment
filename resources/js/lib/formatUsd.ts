const usd = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
});

const estimateUsd = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    maximumFractionDigits: 6,
});

export function formatUsd(amount: string | number): string {
    const dollars = Number(amount);

    return dollars > 0 && dollars < 0.01 ? '<$0.01' : usd.format(dollars);
}

export function formatUsdRange(
    minimum: string | number,
    maximum: string | number,
): string {
    const lower = estimateUsd.format(Number(minimum));
    const upper = estimateUsd.format(Number(maximum));

    return lower === upper ? lower : `${lower}–${upper}`;
}
