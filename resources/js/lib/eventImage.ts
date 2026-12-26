export interface CardImage {
    src: string;
    srcset?: string;
    sizes?: string;
}

const WIDTHS = [320, 480, 640, 960, 1280];

// Mirrors the grid in Events/Index.vue. The image is always 192px tall, so a
// 5:3 file narrower than 320px would be stretched to cover the box.
const SIZES = [
    '(min-width: 1024px) 320px',
    '(min-width: 768px) max(320px, calc(50vw - 78px))',
    'max(320px, calc(100vw - 82px))',
].join(', ');

const BARE_UNSPLASH_PHOTO =
    /^https:\/\/images\.unsplash\.com\/photo-[A-Za-z0-9_-]+$/;

/**
 * Bare Unsplash URLs serve the multi-megabyte original. Any other URL is used
 * as it is, because changing it could break a signature or undo chosen options.
 */
export function eventCardImage(url: string): CardImage {
    if (!BARE_UNSPLASH_PHOTO.test(url)) {
        return { src: url };
    }

    const resized = (width: number) =>
        `${url}?auto=format&fit=crop&w=${width}&h=${(width * 3) / 5}&q=75`;

    // "src" comes last so that the browser never starts on the fallback file.
    return {
        sizes: SIZES,
        srcset: WIDTHS.map((width) => `${resized(width)} ${width}w`).join(', '),
        src: resized(640),
    };
}
