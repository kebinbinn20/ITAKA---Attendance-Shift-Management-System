# ITAKA local face verification

The face service runs on the same computer as Laravel and binds only to
`127.0.0.1`. Camera images are sent to Laravel and this local service for
matching; they are not sent to a third-party service or written to disk.
Laravel stores only an encrypted 128-number face descriptor.

The attendance workflow does not require this service. Clock actions use the
authenticated employee account, assigned schedule, and location check; the
attendance photo is retained as evidence and is not matched against a face
template.

## Setup on Windows

1. Install Python 3.11 or 3.12 (64-bit) and make sure `python` is available
   in PowerShell.
2. From the project root, download the verified models and install the local
   service dependencies:

   ```powershell
   python .\face_service\setup.py
   ```

3. Apply the database changes:

   ```powershell
   php artisan migrate
   ```

4. Put a long random token in the project `.env` as `FACE_SERVICE_TOKEN`, then
   start the face service from the project root in a separate PowerShell window:

   ```powershell
   .\face_service\start.ps1
   ```

   The script reads the token from `.env` without printing it. Keep this window
   open while using face enrollment or attendance.

5. Start Laravel separately with `php artisan serve`. For production, serve the
   application over HTTPS because browsers require a secure context for camera
   and location access.

Configure these values in `.env`:

```dotenv
FACE_SERVICE_URL=http://127.0.0.1:8765
FACE_SERVICE_TOKEN=use-the-same-random-value-as-in-the-service-session
FACE_MATCH_THRESHOLD=0.363
```

Existing employees must be enrolled by HR from **Data Karyawan** before they
can clock in. New employee enrollment captures a reference image during
account creation. HR must confirm that the employee has consented.
HR can remove a template from the same employee row if consent is withdrawn;
the employee must be enrolled again before attending.

HR can set the location radius on the **Lokasi & Peta** page. The saved
schedule snapshots remain the attendance geofence, and every attendance step
checks the current location against that snapshot.

## Model notes

The service uses OpenCV Zoo YuNet for face detection (MIT licensed) and SFace
for face embeddings (Apache-2.0 licensed). `setup.ps1` downloads the ONNX
models from the OpenCV Zoo repository:

- https://github.com/opencv/opencv_zoo/tree/main/models/face_detection_yunet
- https://github.com/opencv/opencv_zoo/tree/main/models/face_recognition_sface

The default cosine threshold is a starting point from the model's sample
usage, not a guarantee of accuracy for every camera or population. Validate
it with consenting employees before using attendance results operationally.
This implementation matches identity but does not perform liveness detection;
a photo or video replay may fool the camera. Location checks verify reported
coordinates at each button press, not continuous presence during the shift.
