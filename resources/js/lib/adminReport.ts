export const reportPeriods = [7, 30, 90];

export const generationIssues = [
    { value: 'needs-review', label: 'Needs review' },
    { value: 'delayed', label: 'Delayed' },
    { value: 'missing-cost', label: 'Missing cost' },
] as const;

const date = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
    timeZone: 'UTC',
});

const dateTime = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'UTC',
});

export function formatReportDate(value: string | null, showTime = false) {
    return value ? (showTime ? dateTime : date).format(new Date(value)) : '—';
}
