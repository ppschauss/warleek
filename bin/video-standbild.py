#!/usr/bin/env python3
"""Warleek — Standbilder aus einem Entwickler-Video ins Hausformat bringen.

Hintergrund: BULKHEAD veröffentlicht Ankündigungen regelmäßig als Video, und
das Entscheidende steht dort oft nur im Bild, nicht im Ton. Die Standbilder
sind dann der Beleg. Dieses Skript macht aus den rohen Einzelbildern das
Format, das Guides und Beiträge erwarten: 1024 × 576, WebP, leicht
entsättigt, damit sie neben den Pressekit-Bildern nicht herausstechen.

Bilder vorher aus dem Video holen (ffmpeg, hier über ein Wegwerf-Container,
weil auf dem Host kein ffmpeg liegt):

    ffmpeg -ss <sekunde> -i video.mp4 -frames:v 1 -q:v 1 <name>.jpg

Aufruf:  python3 bin/video-standbild.py <quellordner> <ziel>
         <ziel> ist entweder `content` (Titelbilder, landen in
         plugin/warleek-core/content/img/) oder ein Pfad, etwa
         content-src/blog/img für Bilder im Fließtext.

Jede Datei behält ihren Namen, bekommt die Endung .webp und wird nur
geschrieben, wenn sie sich geändert hat — sonst wächst das Repository bei
jedem Lauf um identische Binärdateien.

Fallstrick: Das Quellmaterial ist 16:9. Ein Bild mit anderem Seitenverhältnis
wird mittig beschnitten statt verzerrt; das ist bei eingeblendetem Text
(Einblendungen, Preisschilder) selten das, was man will — solche Bilder also
vorher selbst passend schneiden.
"""
import os, sys
from PIL import Image, ImageEnhance

W, H = 1024, 576
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def cover(im, w, h):
    r = max(w / im.width, h / im.height)
    im = im.resize((max(1, round(im.width * r)), max(1, round(im.height * r))), Image.LANCZOS)
    x = (im.width - w) // 2
    y = (im.height - h) // 2
    return im.crop((x, y, x + w, y + h))


def main():
    if len(sys.argv) < 3:
        sys.exit(__doc__)
    quelle = sys.argv[1]
    ziel = sys.argv[2]
    if ziel == "content":
        ziel = os.path.join(ROOT, "plugin", "warleek-core", "content", "img")
    ziel = ziel if os.path.isabs(ziel) else os.path.join(ROOT, ziel)
    os.makedirs(ziel, exist_ok=True)

    n = 0
    for datei in sorted(os.listdir(quelle)):
        name, endung = os.path.splitext(datei)
        if endung.lower() not in (".jpg", ".jpeg", ".png", ".webp"):
            continue
        im = Image.open(os.path.join(quelle, datei)).convert("RGB")
        im = cover(im, W, H)
        # Minimal entsättigt: Videokompression überzeichnet Grün und Orange,
        # und die Bilder stehen später neben ruhigeren Pressekit-Aufnahmen.
        im = ImageEnhance.Color(im).enhance(0.94)
        pfad = os.path.join(ziel, name + ".webp")
        im.save(pfad, "WEBP", quality=86, method=6)
        print("  %-34s %6d B" % (name + ".webp", os.path.getsize(pfad)))
        n += 1
    print("%d Bild(er) nach %s" % (n, ziel))


if __name__ == "__main__":
    main()
