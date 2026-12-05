import hashlib
import os
import subprocess
import sys
import urllib.request
import venv
from pathlib import Path


ROOT = Path(__file__).resolve().parent
MODEL_DIR = ROOT / "models"
VENV_DIR = ROOT / ".venv"
MODELS = {
    "face_detection_yunet_2023mar.onnx": {
        "url": "https://github.com/opencv/opencv_zoo/raw/refs/heads/main/models/face_detection_yunet/face_detection_yunet_2023mar.onnx",
        "sha256": "8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4",
    },
    "face_recognition_sface_2021dec.onnx": {
        "url": "https://github.com/opencv/opencv_zoo/raw/refs/heads/main/models/face_recognition_sface/face_recognition_sface_2021dec.onnx",
        "sha256": "0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79",
    },
}


def file_sha256(path):
    digest = hashlib.sha256()
    with path.open("rb") as model:
        for chunk in iter(lambda: model.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def download_model(filename, details):
    destination = MODEL_DIR / filename
    if destination.is_file() and file_sha256(destination) == details["sha256"]:
        return

    temporary = destination.with_suffix(destination.suffix + ".download")
    request = urllib.request.Request(
        details["url"], headers={"User-Agent": "ITAKA-local-face-setup"}
    )
    try:
        with urllib.request.urlopen(request, timeout=120) as response:
            with temporary.open("wb") as model:
                while True:
                    chunk = response.read(1024 * 1024)
                    if not chunk:
                        break
                    model.write(chunk)

        if file_sha256(temporary) != details["sha256"]:
            raise RuntimeError(f"SHA-256 verification failed for {filename}.")
        os.replace(temporary, destination)
    finally:
        if temporary.exists():
            temporary.unlink()


def main():
    if sys.version_info < (3, 11) or sys.version_info >= (3, 13):
        raise RuntimeError("Use Python 3.11 or 3.12 (64-bit) to set up the face service.")

    MODEL_DIR.mkdir(parents=True, exist_ok=True)
    for filename, details in MODELS.items():
        download_model(filename, details)

    if not VENV_DIR.exists():
        venv.create(VENV_DIR, with_pip=True)

    python = VENV_DIR / "Scripts" / "python.exe" if os.name == "nt" else VENV_DIR / "bin" / "python"
    subprocess.check_call(
        [str(python), "-m", "pip", "install", "-r", str(ROOT / "requirements.txt")]
    )
    print("Face service setup completed.")


if __name__ == "__main__":
    main()
