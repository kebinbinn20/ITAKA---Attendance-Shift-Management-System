import base64
import binascii
import hmac
import json
import os
import re
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

import cv2
import numpy as np


ROOT = Path(__file__).resolve().parent
MODEL_DIR = ROOT / "models"
DETECTOR_PATH = MODEL_DIR / "face_detection_yunet_2023mar.onnx"
RECOGNIZER_PATH = MODEL_DIR / "face_recognition_sface_2021dec.onnx"
TOKEN = os.environ.get("FACE_SERVICE_TOKEN", "")
HOST = "127.0.0.1"
PORT = int(os.environ.get("FACE_SERVICE_PORT", "8765"))
MAX_IMAGE_BYTES = 3_500_000
MODEL_LOCK = threading.Lock()


class RecognitionError(Exception):
    pass


def load_models():
    if not TOKEN:
        raise RuntimeError("Set FACE_SERVICE_TOKEN before starting the face service.")
    if not DETECTOR_PATH.is_file() or not RECOGNIZER_PATH.is_file():
        raise RuntimeError("Face models are missing. Run face_service\\setup.ps1 first.")

    detector = cv2.FaceDetectorYN.create(
        str(DETECTOR_PATH), "", (320, 320), 0.9, 0.3, 5000
    )
    recognizer = cv2.FaceRecognizerSF.create(str(RECOGNIZER_PATH), "")
    return detector, recognizer


DETECTOR, RECOGNIZER = load_models()


def extract_descriptor(data_uri):
    match = re.fullmatch(r"data:image/jpeg;base64,([A-Za-z0-9+/=]+)", data_uri)
    if not match:
        raise RecognitionError("Kirim foto wajah dalam format JPEG.")

    try:
        image_bytes = base64.b64decode(match.group(1), validate=True)
    except binascii.Error as error:
        raise RecognitionError("Data foto tidak valid.") from error

    if not image_bytes or len(image_bytes) > MAX_IMAGE_BYTES:
        raise RecognitionError("Ukuran foto melebihi batas. Ambil ulang foto dengan resolusi lebih rendah.")

    image = cv2.imdecode(np.frombuffer(image_bytes, dtype=np.uint8), cv2.IMREAD_COLOR)
    if image is None:
        raise RecognitionError("Foto tidak dapat dibaca.")

    height, width = image.shape[:2]
    if width > 1920 or height > 1920:
        raise RecognitionError("Resolusi foto terlalu besar.")

    with MODEL_LOCK:
        DETECTOR.setInputSize((width, height))
        _, faces = DETECTOR.detect(image)
        if faces is None or len(faces) == 0:
            raise RecognitionError("Tidak ada wajah terdeteksi. Pastikan wajah terlihat jelas.")
        if len(faces) != 1:
            raise RecognitionError("Pastikan hanya satu wajah berada di depan kamera.")

        aligned = RECOGNIZER.alignCrop(image, faces[0])
        descriptor = RECOGNIZER.feature(aligned).reshape(-1).astype(np.float32)

    if descriptor.size != 128 or not np.isfinite(descriptor).all():
        raise RecognitionError("Model wajah menghasilkan data yang tidak valid.")

    magnitude = float(np.linalg.norm(descriptor))
    if magnitude == 0:
        raise RecognitionError("Wajah tidak dapat dikenali. Ambil ulang foto.")

    return (descriptor / magnitude).astype(float).tolist()


class FaceServiceHandler(BaseHTTPRequestHandler):
    server_version = "ITAKA-Face-Service"

    def do_POST(self):
        if self.path != "/descriptor":
            self.respond(404, {"error": "Endpoint tidak ditemukan."})
            return

        supplied_token = self.headers.get("Authorization", "")
        if not hmac.compare_digest(supplied_token, f"Bearer {TOKEN}"):
            self.respond(401, {"error": "Unauthorized."})
            return

        try:
            content_length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            self.respond(400, {"error": "Ukuran permintaan tidak valid."})
            return

        if content_length <= 0 or content_length > 5_000_000:
            self.respond(413, {"error": "Ukuran permintaan tidak valid."})
            return

        try:
            body = json.loads(self.rfile.read(content_length))
        except (json.JSONDecodeError, UnicodeDecodeError):
            self.respond(400, {"error": "Format permintaan tidak valid."})
            return

        image = body.get("image") if isinstance(body, dict) else None
        if not isinstance(image, str):
            self.respond(422, {"error": "Foto wajah wajib dikirim."})
            return

        try:
            descriptor = extract_descriptor(image)
        except RecognitionError as error:
            self.respond(422, {"error": str(error)})
            return

        self.respond(200, {"descriptor": descriptor})

    def respond(self, status, payload):
        response = json.dumps(payload, separators=(",", ":")).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(response)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(response)

    def log_message(self, format_string, *args):
        print(f"{self.address_string()} - {format_string % args}")


if __name__ == "__main__":
    print(f"ITAKA face service listening on http://{HOST}:{PORT}")
    ThreadingHTTPServer((HOST, PORT), FaceServiceHandler).serve_forever()
