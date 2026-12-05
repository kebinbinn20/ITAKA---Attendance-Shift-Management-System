<form class="form-grid map-form" method="post" action="{{ $action }}" data-map-form>
    @csrf @if($method !== 'POST')@method($method)@endif
    <label>Nama lokasi<input name="name" maxlength="150" required value="{{ old('name', $location->name ?? '') }}"></label>
    <label>Alamat<textarea name="address" maxlength="500" rows="2">{{ old('address', $location->address ?? '') }}</textarea></label>
    <label>Latitude<input name="latitude" type="number" step="0.0000001" min="-90" max="90" required value="{{ old('latitude', $location->latitude ?? '') }}"></label>
    <label>Longitude<input name="longitude" type="number" step="0.0000001" min="-180" max="180" required value="{{ old('longitude', $location->longitude ?? '') }}"></label>
    <label>Radius geofence (meter, maksimal 50)<input name="radius_meters" type="number" min="10" max="50" required value="{{ old('radius_meters', $location->radius_meters ?? 25) }}"></label>
    <div class="map-preview span-two">
        <div class="map-placeholder" data-map-placeholder>Masukkan latitude dan longitude untuk melihat pratinjau lokasi.</div>
        <iframe title="Peta lokasi kerja" loading="lazy" referrerpolicy="no-referrer" src="about:blank" data-map-frame hidden></iframe>
        <div class="map-actions" data-map-actions hidden>
            <a class="button button-small button-outline" data-map-google-link target="_blank" rel="noopener noreferrer">Lihat di Google Maps</a>
        </div>
        <small>Gunakan tombol +/− pada peta untuk zoom. Ubah koordinat lalu simpan untuk memperbarui titik kerja; detail jalan atau bangunan bergantung pada data peta.</small>
    </div>
    <div><button class="button button-primary" type="submit">{{ isset($location) ? 'Simpan Lokasi' : 'Tambah Lokasi' }}</button></div>
</form>
