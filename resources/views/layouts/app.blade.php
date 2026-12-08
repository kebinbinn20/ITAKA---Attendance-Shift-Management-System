<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'ITAKA') · ITAKA</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ auth()->user()->role === 'hr' ? route('hr.home') : route('employee.home') }}">
            <img class="brand-mark" src="{{ asset('images/itaka-logo.png') }}" alt="Logo ITAKA">
            <span><strong>ITAKA</strong></span>
        </a>
        <div class="side-label">MENU UTAMA</div>
        <nav class="side-nav">
            @if(auth()->user()->role === 'hr')
                @foreach([
                    'dashboard' => ['Dashboard', 'dashboard'],
                    'employees' => ['Master Karyawan', 'employees'],
                    'schedules' => ['Jadwal Shift', 'calendar'],
                    'shifts' => ['Pengaturan Shift', 'clock'],
                    'locations' => ['Lokasi Kantor', 'location'],
                    'corrections' => ['Koreksi Absensi', 'corrections'],
                    'lateness' => ['Keterlambatan', 'clock'],
                    'attendance-recap' => ['Rekap Absensi', 'reports'],
                    'employee-recap' => ['Rekap per Karyawan', 'employees'],
                    'incomplete' => ['Absensi Tidak Lengkap', 'corrections'],
                ] as $key => [$label, $icon])
                    <a class="{{ (($section ?? 'dashboard') === $key || (($section ?? '') === 'reports' && $key === 'attendance-recap')) ? 'active' : '' }}" href="{{ route('hr.home', ['section' => $key === 'dashboard' ? null : $key]) }}">
                        @include('partials.icon', ['name' => $icon]){{ $label }}
                    </a>
                @endforeach
            @else
                <a class="{{ request()->routeIs('employee.home') ? 'active' : '' }}" href="{{ route('employee.home') }}">@include('partials.icon', ['name' => 'clock'])Absensi Saya</a>
                <a class="{{ request()->routeIs('employee.corrections.index') ? 'active' : '' }}" href="{{ route('employee.corrections.index') }}">@include('partials.icon', ['name' => 'corrections'])Koreksi Absensi</a>
                <a class="{{ request()->routeIs('employee.history') ? 'active' : '' }}" href="{{ route('employee.history') }}">@include('partials.icon', ['name' => 'history'])Riwayat Kehadiran</a>
            @endif
        </nav>
        <div class="sidebar-bottom">
            <div class="profile-chip">
                <span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                <span><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->role === 'hr' ? 'HR Administrator' : (auth()->user()->job_title ?: 'Karyawan') }}</small></span>
            </div>
            <form method="post" action="{{ route('logout') }}">@csrf
                <button class="logout-button" type="submit">@include('partials.icon', ['name' => 'logout'])Keluar dari sistem</button>
            </form>
        </div>
    </aside>

    <main class="main-area">
        @php($currentTime = now()->timezone(config('app.timezone')))
        <header class="topbar">
            <div>
                <div class="eyebrow">{{ auth()->user()->role === 'hr' ? 'HUMAN RESOURCES · ITAKA' : 'PORTAL KARYAWAN · ITAKA' }}</div>
                <h1>@yield('heading', 'Portal Kehadiran')</h1>
                <p>@yield('subheading', 'Kelola jadwal, absensi, dan laporan perusahaan')</p>
            </div>
            <div class="topbar-date"><span class="status-pulse"></span> Waktu Indonesia Barat <strong data-live-clock data-timezone="{{ config('app.timezone') }}" data-timestamp="{{ $currentTime->format('U.v') }}">{{ $currentTime->format('H:i:s') }}</strong></div>
        </header>
        <section class="page-content">
            @if(session('success'))<div class="flash success">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="flash error"><strong>Periksa kembali data berikut:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </section>
    </main>
</div>
<div class="face-modal-backdrop" data-face-modal hidden>
    <div class="face-modal" role="dialog" aria-modal="true" aria-labelledby="face-modal-title">
        <button class="face-modal-close" type="button" data-face-close aria-label="Tutup kamera">×</button>
        <h2 id="face-modal-title" data-face-modal-title>Pendaftaran wajah</h2>
        <p data-face-modal-description>Posisikan satu wajah di tengah kamera.</p>
        <div class="attendance-location-card" data-attendance-location hidden>
            <div class="attendance-location-heading"><span>STATUS LOKASI</span><strong data-attendance-location-name></strong></div>
            <p data-attendance-location-status aria-live="polite">Ambil foto untuk memeriksa koordinat.</p>
        </div>
        <video data-face-video autoplay playsinline muted></video>
        <img data-face-preview alt="Pratinjau foto absensi" hidden>
        <p class="face-modal-message" data-face-message></p>
        <div class="face-modal-actions">
            <button class="button button-outline" type="button" data-face-take>Ambil Foto</button>
            <button class="button button-primary" type="button" data-attendance-save hidden disabled>Simpan Gambar</button>
            <button class="button button-outline" type="button" data-face-retake hidden>Mulai Ulang Gambar</button>
        </div>
    </div>
</div>
<script>
const clock = document.querySelector('[data-live-clock]');
if (clock) {
    const formatter = new Intl.DateTimeFormat('id-ID', {
        timeZone: clock.dataset.timezone,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23'
    });
    const initialTime = Number(clock.dataset.timestamp) * 1000;
    const startedAt = Date.now();
    const updateClock = () => {
        const parts = formatter.formatToParts(new Date(initialTime + Date.now() - startedAt));
        const hour = parts.find((part) => part.type === 'hour').value;
        const minute = parts.find((part) => part.type === 'minute').value;
        const second = parts.find((part) => part.type === 'second').value;
        clock.textContent = `${hour}:${minute}:${second}`;
    };
    updateClock();
    window.setInterval(updateClock, 1000);
}

const faceModal = document.querySelector('[data-face-modal]');
let openFaceModal = null;
if (faceModal) {
    const faceVideo = faceModal.querySelector('[data-face-video]');
    const faceMessage = faceModal.querySelector('[data-face-message]');
    const attendanceSaveButton = faceModal.querySelector('[data-attendance-save]');
    const faceTakeButton = faceModal.querySelector('[data-face-take]');
    const faceModalTitle = faceModal.querySelector('[data-face-modal-title]');
    const faceModalDescription = faceModal.querySelector('[data-face-modal-description]');
    const attendanceLocationCard = faceModal.querySelector('[data-attendance-location]');
    const attendanceLocationName = faceModal.querySelector('[data-attendance-location-name]');
    const attendanceLocationStatus = faceModal.querySelector('[data-attendance-location-status]');
    const facePreview = faceModal.querySelector('[data-face-preview]');
    const faceRetakeButton = faceModal.querySelector('[data-face-retake]');
    const faceCloseButton = faceModal.querySelector('[data-face-close]');
    let cameraStream = null;
    let pendingForm = null;
    let cameraRequestId = 0;
    let attendancePhotoCaptured = false;
    let locationRequest = null;

    const distanceMeters = (latitudeA, longitudeA, latitudeB, longitudeB) => {
        const earthRadius = 6371000;
        const toRadians = (degrees) => degrees * Math.PI / 180;
        const latitudeDifference = toRadians(latitudeB - latitudeA);
        const longitudeDifference = toRadians(longitudeB - longitudeA);
        const value = Math.sin(latitudeDifference / 2) ** 2
            + Math.cos(toRadians(latitudeA)) * Math.cos(toRadians(latitudeB))
            * Math.sin(longitudeDifference / 2) ** 2;
        return earthRadius * 2 * Math.asin(Math.sqrt(value));
    };

    const requestDeviceLocation = () => new Promise((resolve) => {
        if (!navigator.geolocation) {
            resolve({unavailable: true});
            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => resolve({position}),
            (error) => resolve({error}),
            {enableHighAccuracy: true, timeout: 6000, maximumAge: 15000}
        );
    });

    const prefetchAttendanceLocation = (form, requestId) => {
        if (!navigator.geolocation) return;

        const request = requestDeviceLocation();
        locationRequest = request;
        attendanceLocationStatus.textContent = `Menyiapkan koordinat GPS untuk radius maksimal ${form.dataset.locationRadius || '—'} m...`;
        attendanceLocationStatus.dataset.state = 'pending';
        request.then((result) => {
            if (locationRequest !== request || requestId !== cameraRequestId
                || pendingForm !== form || attendancePhotoCaptured) return;

            if (result.position) {
                attendanceLocationStatus.textContent = 'Koordinat GPS siap. Ambil foto untuk memeriksa jarak.';
                return;
            }

            locationRequest = null;
            attendanceLocationStatus.textContent = result.error?.code === result.error.PERMISSION_DENIED
                ? 'Izin lokasi ditolak. Aktifkan izin lokasi browser.'
                : 'Lokasi belum terbaca. Pastikan GPS aktif.';
            attendanceLocationStatus.dataset.state = 'error';
        });
    };

    const stopCamera = () => {
        if (cameraStream) {
            cameraStream.getTracks().forEach((track) => track.stop());
            cameraStream = null;
        }
        faceVideo.srcObject = null;
    };

    const closeFaceModal = () => {
        cameraRequestId += 1;
        stopCamera();
        faceModal.hidden = true;
        pendingForm = null;
        locationRequest = null;
        attendancePhotoCaptured = false;
        facePreview.hidden = true;
        facePreview.removeAttribute('src');
        faceVideo.hidden = false;
        faceTakeButton.hidden = false;
        faceTakeButton.disabled = false;
        faceRetakeButton.hidden = true;
        faceRetakeButton.disabled = false;
        faceCloseButton.hidden = false;
        attendanceSaveButton.hidden = true;
        attendanceSaveButton.disabled = true;
    };

    const cancelFaceModal = () => {
        if (pendingForm) {
            const image = pendingForm.querySelector('[data-face-image]');
            const attendancePhoto = pendingForm.querySelector('[data-attendance-photo]');
            const latitude = pendingForm.querySelector('[name="latitude"]');
            const longitude = pendingForm.querySelector('[name="longitude"]');
            const status = pendingForm.querySelector('[data-face-status]');
            const faceToggle = pendingForm.querySelector('[data-face-toggle]');
            const submitButton = pendingForm.querySelector('[data-face-submit]');
            if (image) image.value = '';
            if (attendancePhoto) attendancePhoto.value = '';
            if (latitude) latitude.value = '';
            if (longitude) longitude.value = '';
            if (status) status.textContent = '';
            if (faceToggle) faceToggle.checked = false;
            if (submitButton) submitButton.disabled = true;
        }
        closeFaceModal();
    };

    const resetAttendanceCapture = () => {
        if (!pendingForm || !attendancePhotoCaptured) return;

        const form = pendingForm;
        const image = form.querySelector('[data-face-image]');
        const attendancePhoto = form.querySelector('[data-attendance-photo]');
        const latitude = form.querySelector('[name="latitude"]');
        const longitude = form.querySelector('[name="longitude"]');
        if (image) image.value = '';
        if (attendancePhoto) attendancePhoto.value = '';
        if (latitude) latitude.value = '';
        if (longitude) longitude.value = '';

        attendancePhotoCaptured = false;
        facePreview.hidden = true;
        facePreview.removeAttribute('src');
        faceVideo.hidden = false;
        faceTakeButton.hidden = false;
        faceTakeButton.disabled = false;
        faceRetakeButton.hidden = true;
        faceRetakeButton.disabled = false;
        attendanceSaveButton.hidden = false;
        attendanceSaveButton.disabled = true;
        attendanceLocationStatus.textContent = `Radius maksimal ${form.dataset.locationRadius || '—'} m. Ambil foto untuk memeriksa lokasi.`;
        attendanceLocationStatus.dataset.state = 'pending';
        faceMessage.textContent = '';
        locationRequest = null;
        prefetchAttendanceLocation(form, cameraRequestId);
    };

    openFaceModal = async (form) => {
        if (!form.querySelector('[data-face-image]')) {
            alert('Form ini belum siap menerima foto wajah.');
            return;
        }
        form.querySelector('[data-face-image]').value = '';
        const attendancePhoto = form.querySelector('[data-attendance-photo]');
        if (attendancePhoto) attendancePhoto.value = '';
        facePreview.hidden = true;
        facePreview.removeAttribute('src');
        faceVideo.hidden = false;
        faceTakeButton.hidden = false;
        faceTakeButton.disabled = false;
        faceRetakeButton.hidden = true;
        faceRetakeButton.disabled = false;
        faceCloseButton.hidden = false;
        attendancePhotoCaptured = false;
        const latitude = form.querySelector('[name="latitude"]');
        const longitude = form.querySelector('[name="longitude"]');
        if (latitude) latitude.value = '';
        if (longitude) longitude.value = '';
        const submitButton = form.querySelector('[data-face-submit]');
        if (submitButton) submitButton.disabled = true;
        const isAttendance = form.hasAttribute('data-attendance-form');
        const attendanceAction = form.querySelector('[data-attendance-action]');
        const actionLabel = attendanceAction?.querySelector('strong')?.textContent?.trim();
        faceModalTitle.textContent = isAttendance ? `Presensi ${actionLabel || ''}` : 'Pendaftaran wajah';
        faceModalDescription.textContent = isAttendance
            ? 'Ambil foto dan koordinat lokasi. Keduanya disimpan sebagai bukti absensi dan dapat dilihat di Riwayat Kehadiran.'
            : 'Posisikan satu wajah di tengah kamera dengan pencahayaan yang cukup.';
        faceTakeButton.textContent = isAttendance ? 'Ambil Foto & Koordinat' : 'Ambil Foto';
        faceTakeButton.disabled = false;
        attendanceSaveButton.hidden = !isAttendance;
        attendanceSaveButton.disabled = true;
        attendanceSaveButton.textContent = 'Simpan Gambar';
        attendanceLocationCard.hidden = !isAttendance;
        if (isAttendance) {
            attendanceLocationName.textContent = form.dataset.locationName || 'Lokasi kerja';
            attendanceLocationStatus.textContent = `Radius maksimal ${form.dataset.locationRadius || '—'} m. Ambil foto untuk memeriksa lokasi.`;
            attendanceLocationStatus.dataset.state = 'pending';
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            const faceToggle = form.querySelector('[data-face-toggle]');
            if (faceToggle) faceToggle.checked = false;
            alert('Kamera tidak tersedia. Buka aplikasi melalui HTTPS atau localhost dan izinkan akses kamera.');
            return;
        }

        const requestId = ++cameraRequestId;
        pendingForm = form;
        faceMessage.textContent = '';
        faceModal.hidden = false;
        locationRequest = null;
        if (isAttendance) prefetchAttendanceLocation(form, requestId);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: {facingMode: 'user', width: {ideal: 640}, height: {ideal: 480}}
            });
            if (requestId !== cameraRequestId || pendingForm !== form) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }
            cameraStream = stream;
            faceVideo.srcObject = cameraStream;
            await faceVideo.play();
            if (requestId !== cameraRequestId) stopCamera();
        } catch (error) {
            if (requestId !== cameraRequestId) return;
            closeFaceModal();
            const faceToggle = form.querySelector('[data-face-toggle]');
            if (faceToggle) faceToggle.checked = false;
            alert(error.name === 'NotAllowedError'
                ? 'Akses kamera ditolak. Izinkan kamera di browser lalu coba lagi.'
                : 'Kamera gagal dibuka. Pastikan kamera tidak sedang digunakan aplikasi lain.');
        }
    };

    document.querySelectorAll('[data-face-toggle]').forEach((toggle) => {
        toggle.addEventListener('change', () => {
            const form = toggle.closest('form');
            if (toggle.checked) {
                openFaceModal(form);
                return;
            }
            if (pendingForm === form) {
                cancelFaceModal();
                return;
            }

            const image = form.querySelector('[data-face-image]');
            const status = form.querySelector('[data-face-status]');
            const submitButton = form.querySelector('[data-face-submit]');
            if (image) image.value = '';
            if (status) status.textContent = '';
            if (submitButton) submitButton.disabled = true;
        });
    });

    faceRetakeButton.addEventListener('click', resetAttendanceCapture);
    faceCloseButton.addEventListener('click', cancelFaceModal);
    faceModal.addEventListener('click', (event) => {
        if (event.target === faceModal && !attendancePhotoCaptured) cancelFaceModal();
    });

    const takePhoto = () => {
        if (!pendingForm || !faceVideo.videoWidth || !faceVideo.videoHeight) {
            faceMessage.textContent = 'Kamera belum siap. Tunggu sebentar lalu coba lagi.';
            return;
        }

        const canvas = document.createElement('canvas');
        const scale = Math.min(1, 720 / faceVideo.videoWidth, 540 / faceVideo.videoHeight);
        canvas.width = Math.round(faceVideo.videoWidth * scale);
        canvas.height = Math.round(faceVideo.videoHeight * scale);
        canvas.getContext('2d').drawImage(faceVideo, 0, 0, canvas.width, canvas.height);
        const form = pendingForm;
        const imageData = canvas.toDataURL('image/jpeg', 0.85);
        form.querySelector('[data-face-image]').value = imageData;
        const status = form.querySelector('[data-face-status]');
        const isAttendance = form.hasAttribute('data-attendance-form');
        if (status) status.textContent = 'Foto diambil. Template wajah terenkripsi digunakan untuk pencocokan absensi.';
        const submitButton = form.querySelector('[data-face-submit]');
        if (submitButton) submitButton.disabled = false;
        if (isAttendance) {
            attendancePhotoCaptured = true;
            const photoCanvas = document.createElement('canvas');
            photoCanvas.width = canvas.width;
            photoCanvas.height = canvas.height;
            const photoContext = photoCanvas.getContext('2d');
            photoContext.translate(photoCanvas.width, 0);
            photoContext.scale(-1, 1);
            photoContext.drawImage(canvas, 0, 0);
            const attendancePhotoData = photoCanvas.toDataURL('image/jpeg', 0.85);
            const attendancePhoto = form.querySelector('[data-attendance-photo]');
            if (attendancePhoto) attendancePhoto.value = attendancePhotoData;
            facePreview.src = attendancePhotoData;
            facePreview.hidden = false;
            faceVideo.hidden = true;
            faceTakeButton.hidden = true;
            faceRetakeButton.hidden = false;
            faceRetakeButton.disabled = true;
            const latitude = form.querySelector('[name="latitude"]');
            const longitude = form.querySelector('[name="longitude"]');
            latitude.value = '';
            longitude.value = '';
            attendanceSaveButton.hidden = false;
            attendanceSaveButton.disabled = true;
            faceTakeButton.disabled = true;
            attendanceLocationStatus.textContent = 'Foto diambil. Sedang membaca koordinat perangkat...';
            attendanceLocationStatus.dataset.state = 'pending';
            faceMessage.textContent = 'Mengambil titik GPS untuk mencatat absensi.';
            const requestId = cameraRequestId;
            let currentLocationRequest = locationRequest;
            locationRequest = null;
            if (!currentLocationRequest) currentLocationRequest = requestDeviceLocation();
            currentLocationRequest.then(({position, error, unavailable}) => {
                if (requestId !== cameraRequestId || pendingForm !== form) return;

                if (unavailable) {
                    attendanceLocationStatus.textContent = 'Browser tidak menyediakan akses koordinat. Aktifkan lokasi atau gunakan browser lain.';
                    attendanceLocationStatus.dataset.state = 'error';
                    faceRetakeButton.disabled = false;
                    return;
                }
                if (error || !position) {
                    attendanceLocationStatus.textContent = error?.code === error.PERMISSION_DENIED
                        ? 'Izin lokasi ditolak. Aktifkan izin lokasi browser, lalu ambil ulang foto dan koordinat.'
                        : 'Koordinat tidak terbaca. Pastikan GPS aktif, lalu ambil ulang foto dan koordinat.';
                    attendanceLocationStatus.dataset.state = 'error';
                    faceMessage.textContent = 'Foto belum dapat dikirim tanpa koordinat lokasi.';
                    faceRetakeButton.disabled = false;
                    return;
                }

                const currentLatitude = position.coords.latitude;
                const currentLongitude = position.coords.longitude;
                const targetLatitude = Number(form.dataset.locationLatitude);
                const targetLongitude = Number(form.dataset.locationLongitude);
                const radius = Number(form.dataset.locationRadius);
                if (![targetLatitude, targetLongitude, radius].every(Number.isFinite)) {
                    attendanceLocationStatus.textContent = 'Koordinat lokasi kantor belum tersedia. Hubungi HR.';
                    attendanceLocationStatus.dataset.state = 'error';
                    faceMessage.textContent = 'Absensi belum dapat dilanjutkan tanpa koordinat lokasi kantor.';
                    faceRetakeButton.disabled = false;
                    return;
                }

                const distance = distanceMeters(currentLatitude, currentLongitude, targetLatitude, targetLongitude);
                const accuracy = Math.round(position.coords.accuracy);
                const withinRadius = distance <= radius;
                const coordinateText = `${currentLatitude.toFixed(6)}, ${currentLongitude.toFixed(6)}`;
                latitude.value = currentLatitude;
                longitude.value = currentLongitude;
                attendanceLocationStatus.textContent = withinRadius
                    ? `Dalam radius (${distance.toFixed(1)} m dari ${attendanceLocationName.textContent}). Koordinat: ${coordinateText}; akurasi GPS ±${accuracy} m.`
                    : `Di luar radius (${distance.toFixed(1)} m; maksimal ${radius} m). Koordinat: ${coordinateText}. Mendekat sedikit ke lokasi kerja lalu ambil ulang.`;
                attendanceLocationStatus.dataset.state = withinRadius ? 'success' : 'error';
                attendanceSaveButton.disabled = !withinRadius;
                faceRetakeButton.disabled = false;
                faceMessage.textContent = withinRadius
                    ? 'Foto dan koordinat siap. Tekan Simpan Gambar untuk mencatat kehadiran.'
                    : 'Absensi belum dapat dikirim karena posisi berada di luar radius kantor.';
            });
            return;
        }
        closeFaceModal();
    };

    faceTakeButton.addEventListener('click', takePhoto);

    attendanceSaveButton.addEventListener('click', () => {
        if (!pendingForm || !pendingForm.querySelector('[data-face-image]').value) {
            faceMessage.textContent = 'Ambil foto wajah terlebih dahulu.';
            return;
        }

        const form = pendingForm;
        const submitter = form.querySelector('[data-attendance-action]');
        const latitude = form.querySelector('[name="latitude"]');
        const longitude = form.querySelector('[name="longitude"]');
        if (!submitter || !latitude || !longitude) {
            faceMessage.textContent = 'Form absensi belum siap. Muat ulang halaman lalu coba lagi.';
            return;
        }
        if (!latitude.value || !longitude.value) {
            faceMessage.textContent = 'Ambil foto dan koordinat lokasi terlebih dahulu.';
            return;
        }

        attendanceSaveButton.disabled = true;
        faceMessage.textContent = 'Menyimpan foto, koordinat, dan waktu absensi...';
        closeFaceModal();
        form.requestSubmit(submitter);
    });
}

document.querySelectorAll('[data-attendance-action]').forEach((button) => {
    button.addEventListener('click', (event) => {
        event.preventDefault();
        const form = button.closest('form');
        if (!openFaceModal) {
            alert('Menu kamera tidak tersedia. Muat ulang halaman lalu coba lagi.');
            return;
        }
        openFaceModal(form);
    });
});

document.querySelectorAll('[data-schedule-add-toggle], [data-schedule-edit-toggle]').forEach((button) => {
    const options = document.getElementById(button.getAttribute('aria-controls'));
    const initialLabel = button.textContent.trim();
    if (!options) return;

    button.addEventListener('click', () => {
        const expanded = button.getAttribute('aria-expanded') === 'true';
        options.hidden = expanded;
        button.setAttribute('aria-expanded', String(!expanded));
        button.textContent = expanded ? initialLabel : 'Tutup';
    });
});

// Memperbarui pratinjau peta saat HR mengubah titik koordinat.
document.querySelectorAll('[data-map-form]').forEach((form) => {
    const frame = form.querySelector('[data-map-frame]');
    const placeholder = form.querySelector('[data-map-placeholder]');
    const mapActions = form.querySelector('[data-map-actions]');
    const googleMapLink = form.querySelector('[data-map-google-link]');
    const lat = form.querySelector('[name="latitude"]');
    const lon = form.querySelector('[name="longitude"]');
    const name = form.querySelector('[name="name"]');
    const address = form.querySelector('[name="address"]');
    const updateGoogleMapLink = () => {
        if (!googleMapLink || !lat || !lon || lat.value.trim() === '' || lon.value.trim() === '') return;
        const latitude = Number(lat.value);
        const longitude = Number(lon.value);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;
        const placeQuery = [name?.value.trim(), address?.value.trim()].filter(Boolean).join(', ');
        const googleQuery = placeQuery || `${latitude},${longitude}`;
        googleMapLink.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(googleQuery)}`;
    };
    const updateMap = () => {
        if (!frame || !lat || !lon) return;
        if (lat.value.trim() === '' || lon.value.trim() === '') {
            frame.hidden = true;
            if (mapActions) mapActions.hidden = true;
            if (placeholder) placeholder.hidden = false;
            return;
        }
        const latitude = Number(lat.value);
        const longitude = Number(lon.value);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;
        const box = `${longitude - 0.0008},${latitude - 0.0005},${longitude + 0.0008},${latitude + 0.0005}`;
        frame.src = `https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent(box)}&layer=mapnik&marker=${latitude}%2C${longitude}`;
        updateGoogleMapLink();
        frame.hidden = false;
        if (mapActions) mapActions.hidden = false;
        if (placeholder) placeholder.hidden = true;
    };
    lat?.addEventListener('input', updateMap);
    lon?.addEventListener('input', updateMap);
    name?.addEventListener('input', updateGoogleMapLink);
    address?.addEventListener('input', updateGoogleMapLink);
    updateMap();
});
</script>
</body>
</html>
