"""Generate the installable-PWA icon set from the official school emblem.

Run: python tools/generate-pwa-icons.py
Outputs into public/assets/img/. Maskable variants keep the emblem inside
the 80% safe zone on a white field so launcher cropping never cuts the
school name.
"""
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
IMG = ROOT / "public" / "assets" / "img"
EMBLEM = IMG / "hadaba-logo.png"
WHITE = (255, 255, 255, 255)


def square_emblem(size: int, background, ratio: float) -> Image.Image:
    canvas = Image.new("RGBA", (size, size), background)
    emblem = Image.open(EMBLEM).convert("RGBA")
    side = int(size * ratio)
    emblem = emblem.resize((side, side), Image.LANCZOS)
    offset = (size - side) // 2
    canvas.paste(emblem, (offset, offset), emblem)
    return canvas


def main() -> None:
    targets = [
        ("icon-192.png", 192, WHITE, 0.94),
        ("icon-512.png", 512, WHITE, 0.94),
        ("maskable-192.png", 192, WHITE, 0.80),
        ("maskable-512.png", 512, WHITE, 0.80),
        ("badge-72.png", 72, WHITE, 0.94),
    ]
    for name, size, background, ratio in targets:
        square_emblem(size, background, ratio).save(IMG / name, optimize=True)
        print(f"wrote {name} ({size}x{size})")


if __name__ == "__main__":
    main()