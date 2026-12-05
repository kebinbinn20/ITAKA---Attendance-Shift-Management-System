<div class="span-two face-capture-control">
    <label class="face-capture-toggle">
        <input type="checkbox" name="biometric_consent" value="1" required data-face-toggle>
        <span>{{ $faceConsentLabel ?? 'Persetujuan karyawan telah dikonfirmasi.' }}</span>
    </label>
    <input type="hidden" name="face_image" data-face-image>
    <small data-face-status></small>
</div>
