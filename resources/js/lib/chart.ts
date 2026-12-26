/** Round axis steps (1, 2 or 5 times a power of ten) that cover the largest value. */
export const axisTicks = (largest: number, count = 4): number[] => {
    if (largest <= 0) {
        return [0, 1];
    }

    const rough = largest / count;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step =
        [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough) ??
        10 * power;
    const ticks = [0];

    while (ticks[ticks.length - 1] < largest) {
        ticks.push(step * ticks.length);
    }

    return ticks;
};

const compact = new Intl.NumberFormat('en-KE', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

/** Axis labels: 800, 1.5K, 20K. */
export const formatCompact = (value: number) => compact.format(value);
