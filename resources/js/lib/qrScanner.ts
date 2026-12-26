type Detector = { detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]> };
type DetectorClass = {
    new (options: { formats: string[] }): Detector;
    getSupportedFormats: () => Promise<string[]>;
};

/** Reads a QR code from the current video frame, or gives null. */
type ReadFrame = (video: HTMLVideoElement) => Promise<string | null>;

/**
 * Uses the browser's own detector when it has one. The fallback is only
 * downloaded by browsers that need it, and everything stays on this device.
 */
const createReader = async (): Promise<ReadFrame> => {
    const Native = (globalThis as { BarcodeDetector?: DetectorClass }).BarcodeDetector;

    if (Native && (await Native.getSupportedFormats().catch((): string[] => [])).includes('qr_code')) {
        const detector = new Native({ formats: ['qr_code'] });

        return async (video) => (await detector.detect(video))[0]?.rawValue ?? null;
    }

    const { default: jsQR } = await import('jsqr');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });

    return async (video) => {
        if (!context || !video.videoWidth) {
            return null;
        }

        // Enough detail for a ticket held up to the camera, and quick on old phones.
        const scale = Math.min(1, 640 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        const image = context.getImageData(0, 0, canvas.width, canvas.height);

        return jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })?.data ?? null;
    };
};

const FRAME_DELAY = 150;

/**
 * Shows the camera in the video element and reports each code it sees.
 * Resolves to a function that switches the camera off.
 */
export const startScanner = async (video: HTMLVideoElement, onCode: (code: string) => void): Promise<() => void> => {
    if (!navigator.mediaDevices?.getUserMedia) {
        throw new DOMException('Camera access needs HTTPS.', 'NotSupportedError');
    }

    const stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'environment' },
        audio: false,
    });
    let running = true;
    const stop = () => {
        running = false;
        stream.getTracks().forEach((track) => track.stop());
        video.srcObject = null;
    };

    try {
        const read = await createReader();
        video.srcObject = stream;
        await video.play();

        const tick = async () => {
            if (!running) {
                return;
            }

            const code = await read(video).catch(() => null);

            if (code && running) {
                onCode(code);
            }

            setTimeout(tick, FRAME_DELAY);
        };
        void tick();
    } catch (error) {
        stop();

        throw error;
    }

    return stop;
};

/** Why the camera didn't start, in words that say what to do about it. */
export const cameraProblem = (error: unknown): string => {
    switch (error instanceof DOMException ? error.name : '') {
        case 'NotAllowedError':
            return 'Camera access is blocked. Allow it in your browser settings, or type the ticket code instead.';
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'No camera was found on this device. Type the ticket code instead.';
        case 'NotReadableError':
            return 'Another app is using the camera. Close it and try again, or type the ticket code instead.';
        case 'NotSupportedError':
            return 'The camera only works over HTTPS. Type the ticket code instead.';
        default:
            return 'The camera could not be started. Type the ticket code instead.';
    }
};

/**
 * A ticket stays in view for many frames. This lets each one through once,
 * and again only after it has been out of view for a while.
 */
export const createRepeatFilter = (quietFor = 3000, now: () => number = Date.now) => {
    let last: { code: string; seen: number } | undefined;

    return (code: string): boolean => {
        const repeated = last?.code === code && now() - last.seen < quietFor;
        last = { code, seen: now() };

        return !repeated;
    };
};
