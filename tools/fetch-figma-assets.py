#!/usr/bin/env python3
"""
Download the Figma image assets into ../images/ and verify the page has every image it needs.

    python3 tools/fetch-figma-assets.py           # download, convert photos to WebP, verify
    python3 tools/fetch-figma-assets.py --check   # only verify what is already in images/

Needs internet access to www.figma.com. Converting the 6 photos to WebP needs Pillow
(pip install pillow). The Figma links in figma-assets.json expire about 7 days after
2026-12-16; after that, re-export the same files from Figma under the same names.
"""
import json, pathlib, re, sys, urllib.request

root = pathlib.Path(__file__).resolve().parent.parent
images = root / "images"
images.mkdir(exist_ok=True)
data = json.loads((root / "tools" / "figma-assets.json").read_text(encoding="utf-8"))
PHOTOS = {"music-launch-hero-bg.png", "music-launch-studio-video.png", "music-launch-course-production.jpg",
          "music-launch-course-mixing.jpg", "music-launch-instructor-dhyan.png", "music-launch-cta-bg.jpg",
          "music-launch-learn-daw.png"}


def download():
    try:
        from PIL import Image
    except ImportError:
        Image = None
        print("Pillow is not installed: photos are saved as PNG but not converted to WebP.\n"
              "Install it with  pip install pillow  and run this script again.\n")
    failed = []
    for url, name in data["assets"]:
        out = images / name
        try:
            req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0 (music-launch asset fetch)"})
            with urllib.request.urlopen(req, timeout=60) as res:
                body = res.read()
            if not body:
                raise ValueError("empty file")
            out.write_bytes(body)
            print(f"ok      {name}  ({len(body):,} bytes)")
            if name in PHOTOS and Image:
                im = Image.open(out).convert("RGB")
                if im.width > 1800:  # shown at most ~1180px wide; 1800px covers high-DPI screens
                    im = im.resize((1800, round(im.height * 1800 / im.width)), Image.LANCZOS)
                webp = out.with_suffix(".webp")
                im.save(webp, "WEBP", quality=86)
                print(f"        -> {webp.name}  {im.size[0]}x{im.size[1]}")
        except Exception as exc:  # noqa: BLE001
            failed.append(name)
            print(f"FAILED  {name}: {exc}")
    print(f"\n{len(data['assets']) - len(failed)} of {len(data['assets'])} Figma assets downloaded.")
    return failed


def verify():
    html = (root / "music-launch-event.html").read_text(encoding="utf-8")
    needed = sorted(set(re.findall(r'(?:src|poster)="(images/[^"]+)"', html)))
    missing = [p for p in needed if not (root / p).is_file() or (root / p).stat().st_size == 0]
    print(f"\nPage references {len(needed)} image files; {len(needed) - len(missing)} present, {len(missing)} missing.")
    for p in missing:
        hint = ""
        print(f"  missing: {p}{hint}")
    return missing


if __name__ == "__main__":
    if "--check" not in sys.argv:
        download()
    sys.exit(1 if verify() else 0)
