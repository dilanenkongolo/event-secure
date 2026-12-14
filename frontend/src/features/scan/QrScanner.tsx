"use client";

import jsQR from "jsqr";
import { useEffect, useRef, useState } from "react";

type Props = {
  /** Appelé avec le texte décodé ; ignoré tant que `paused` est vrai. */
  onDecode: (text: string) => void;
  paused: boolean;
};

type Detector = { detect: (source: CanvasImageSource) => Promise<{ rawValue: string }[]> };

/** Intervalle entre deux analyses d'image (ms) : suffisant à la porte, économe en batterie. */
const SCAN_INTERVAL = 150;
const MAX_WIDTH = 720;

/**
 * Lecture du QR par la caméra arrière. Utilise BarcodeDetector (natif, rapide) quand
 * le navigateur le propose, sinon jsQR. Les images ne quittent jamais l'appareil :
 * seul le texte décodé est envoyé à l'API.
 */
export function QrScanner({ onDecode, paused }: Props) {
  const videoRef = useRef<HTMLVideoElement>(null);
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const onDecodeRef = useRef(onDecode);
  const pausedRef = useRef(paused);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    onDecodeRef.current = onDecode;
    pausedRef.current = paused;
  }, [onDecode, paused]);

  useEffect(() => {
    let stream: MediaStream | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let stopped = false;
    let detector: Detector | null = null;

    const BarcodeDetectorCtor = (globalThis as { BarcodeDetector?: new (o: { formats: string[] }) => Detector })
      .BarcodeDetector;
    if (BarcodeDetectorCtor) {
      try {
        detector = new BarcodeDetectorCtor({ formats: ["qr_code"] });
      } catch {
        detector = null;
      }
    }

    async function tick() {
      if (stopped) return;
      const video = videoRef.current;
      const canvas = canvasRef.current;

      if (!pausedRef.current && video && canvas && video.readyState >= video.HAVE_CURRENT_DATA) {
        try {
          const text = detector ? await detectNative(detector, video) : detectWithJsQr(video, canvas);
          if (text && !pausedRef.current) onDecodeRef.current(text);
        } catch {
          // Image illisible : on retente à l'image suivante
        }
      }
      timer = setTimeout(tick, SCAN_INTERVAL);
    }

    navigator.mediaDevices
      ?.getUserMedia({ video: { facingMode: { ideal: "environment" } }, audio: false })
      .then((media) => {
        if (stopped) {
          media.getTracks().forEach((t) => t.stop());
          return;
        }
        stream = media;
        if (videoRef.current) {
          videoRef.current.srcObject = media;
          void videoRef.current.play();
        }
        tick();
      })
      .catch(() => setError("Caméra indisponible : autorisez l’accès à la caméra, ou saisissez le code manuellement."));

    if (!navigator.mediaDevices) {
      // Contexte non sécurisé (HTTP hors localhost) : la caméra est interdite par le navigateur
      timer = setTimeout(() => setError("Caméra indisponible sur cette connexion (HTTPS requis)."), 0);
    }

    return () => {
      stopped = true;
      clearTimeout(timer);
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, []);

  return (
    <div className="relative aspect-square w-full overflow-hidden rounded-2xl bg-black">
      <video ref={videoRef} muted playsInline className="size-full object-cover" aria-label="Aperçu de la caméra" />
      <canvas ref={canvasRef} className="hidden" />
      <div aria-hidden className="pointer-events-none absolute inset-[15%] rounded-xl border-4 border-white/70" />
      {error ? (
        <p className="absolute inset-x-0 bottom-0 bg-black/70 p-3 text-center text-sm text-white">{error}</p>
      ) : null}
    </div>
  );
}

async function detectNative(detector: Detector, video: HTMLVideoElement): Promise<string | null> {
  const codes = await detector.detect(video);
  return codes[0]?.rawValue ?? null;
}

function detectWithJsQr(video: HTMLVideoElement, canvas: HTMLCanvasElement): string | null {
  const scale = Math.min(1, MAX_WIDTH / video.videoWidth);
  const width = Math.floor(video.videoWidth * scale);
  const height = Math.floor(video.videoHeight * scale);
  if (!width || !height) return null;

  canvas.width = width;
  canvas.height = height;
  const context = canvas.getContext("2d", { willReadFrequently: true });
  if (!context) return null;

  context.drawImage(video, 0, 0, width, height);
  const image = context.getImageData(0, 0, width, height);
  return jsQR(image.data, width, height, { inversionAttempts: "dontInvert" })?.data ?? null;
}
