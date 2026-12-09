"""Prepare website photos.

Put your original photos in assets/img/source/ named exactly as listed in assets/img/README_PHOTOS.md
(hero.jpg, about.jpg, programmes.jpg, faculties.jpg, admissions.jpg, contact.jpg, news.jpg, login.jpg; any of .jpg/.jpeg/.png).
Run:   python3 tools/optimize_images.py
Writes resized WebP and JPG copies to assets/img/ (each under 250 KB) that the site picks up automatically.
Requires:  pip install pillow
"""
import os
import sys

from PIL import Image, ImageOps

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, "assets", "img", "source")
OUT = os.path.join(ROOT, "assets", "img")
SIZES = {"hero": (1920, 1080), "about": (1600, 900), "programmes": (1600, 600), "faculties": (1600, 600), "admissions": (1600, 900),
         "contact": (1600, 900), "news": (1200, 800), "login": (900, 1200)}
LIMIT = 250 * 1024


def save_under_limit(img, path, fmt):
    q = 85
    while q >= 40:
        img.save(path, fmt, quality=q, optimize=True, **({"method": 6} if fmt == "WEBP" else {}))
        if os.path.getsize(path) <= LIMIT:
            return q
        q -= 5
    return q


def main():
    done = 0
    for name, (w, h) in SIZES.items():
        src = next((os.path.join(SRC, name + e) for e in (".jpg", ".jpeg", ".png", ".JPG", ".PNG") if os.path.exists(os.path.join(SRC, name + e))), None)
        if not src:
            print("missing:", name, "(not added yet, the site shows no photo there)")
            continue
        img = ImageOps.exif_transpose(Image.open(src)).convert("RGB")
        img = ImageOps.fit(img, (w, h), Image.LANCZOS)   # crop to the slot's shape
        q1 = save_under_limit(img, os.path.join(OUT, name + ".jpg"), "JPEG")
        q2 = save_under_limit(img, os.path.join(OUT, name + ".webp"), "WEBP")
        print("ok: %s (%dx%d, jpg %d KB, webp %d KB)" % (name, w, h, os.path.getsize(os.path.join(OUT, name + ".jpg")) // 1024, os.path.getsize(os.path.join(OUT, name + ".webp")) // 1024))
        done += 1
    print("%d photo(s) prepared." % done)
    return 0


if __name__ == "__main__":
    sys.exit(main())
