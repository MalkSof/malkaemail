export const formatDate = (date: string) =>
    new Date(date).toLocaleDateString(document.documentElement.lang);

export const formatNumber = (value: number) =>
    value.toLocaleString(document.documentElement.lang);

/** Same look as the Input component, for native selects and textareas. */
export const fieldClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50';

export const formatDateTime = (date: string) =>
    new Date(date).toLocaleString(document.documentElement.lang, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

export const formatPercent = (part: number, total: number) =>
    total === 0
        ? '—'
        : (part / total).toLocaleString(document.documentElement.lang, {
              style: 'percent',
              maximumFractionDigits: 1,
          });
