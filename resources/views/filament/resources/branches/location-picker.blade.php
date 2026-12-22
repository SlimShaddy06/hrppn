<div
    x-data="{
        open: false,
        loadingMap: false,
        mapError: null,
        searchQuery: '',
        searching: false,
        locating: false,
        map: null,
        marker: null,
        circle: null,
        tempLat: null,
        tempLng: null,
        tempRadius: 200,
        placeHint: '',

        currentLat() {
            const val = parseFloat($wire.get('data.latitude'));
            return Number.isFinite(val) ? val : null;
        },

        currentLng() {
            const val = parseFloat($wire.get('data.longitude'));
            return Number.isFinite(val) ? val : null;
        },

        currentRadius() {
            const val = parseInt($wire.get('data.geofence_radius_meters'), 10);
            return Number.isFinite(val) && val >= 50 ? val : 200;
        },

        async openPicker() {
            this.open = true;
            this.mapError = null;
            this.placeHint = '';

            const existingLat = this.currentLat();
            const existingLng = this.currentLng();
            this.tempLat = existingLat !== null ? existingLat : 5.330200;
            this.tempLng = existingLng !== null ? existingLng : 103.140800;
            this.tempRadius = this.currentRadius();

            try {
                await this.ensureLeaflet();
                this.$nextTick(() => {
                    this.initOrUpdateMap();
                });
            } catch (e) {
                this.mapError = @js(__('hrppn.resources.branch.location_picker.map_load_error'));
            }
        },

        closePicker() {
            this.open = false;
        },

        applyLocation() {
            if (this.tempLat !== null && this.tempLng !== null) {
                $wire.set('data.latitude', Number(this.tempLat.toFixed(6)), false);
                $wire.set('data.longitude', Number(this.tempLng.toFixed(6)), false);
                $wire.set('data.geofence_radius_meters', Math.max(50, parseInt(this.tempRadius, 10) || 200), false);
            }
            this.closePicker();
        },

        ensureLeaflet() {
            if (window.L) {
                return Promise.resolve();
            }

            this.loadingMap = true;

            if (!document.getElementById('hrppn-leaflet-css')) {
                const link = document.createElement('link');
                link.id = 'hrppn-leaflet-css';
                link.rel = 'stylesheet';
                link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                document.head.appendChild(link);
            }

            return new Promise((resolve, reject) => {
                const existingScript = document.getElementById('hrppn-leaflet-js');
                if (existingScript) {
                    existingScript.addEventListener('load', () => {
                        this.loadingMap = false;
                        resolve();
                    });
                    existingScript.addEventListener('error', () => {
                        this.loadingMap = false;
                        reject(new Error('Leaflet failed'));
                    });
                    return;
                }

                const script = document.createElement('script');
                script.id = 'hrppn-leaflet-js';
                script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                script.async = true;
                script.onload = () => {
                    this.loadingMap = false;
                    resolve();
                };
                script.onerror = () => {
                    this.loadingMap = false;
                    reject(new Error('Leaflet failed'));
                };
                document.head.appendChild(script);
            });
        },

        initOrUpdateMap() {
            const container = this.$refs.mapContainer;
            if (!container || !window.L) return;

            if (!this.map) {
                this.map = window.L.map(container).setView([this.tempLat, this.tempLng], 16);
                window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap',
                }).addTo(this.map);

                this.marker = window.L.marker([this.tempLat, this.tempLng], { draggable: true }).addTo(this.map);
                this.circle = window.L.circle([this.tempLat, this.tempLng], {
                    radius: this.tempRadius,
                    color: '#0665d0',
                    fillColor: '#0665d0',
                    fillOpacity: 0.15,
                    weight: 2,
                }).addTo(this.map);

                this.marker.on('dragend', (event) => {
                    const pos = event.target.getLatLng();
                    this.setPin(pos.lat, pos.lng, false);
                });

                this.map.on('click', (event) => {
                    this.setPin(event.latlng.lat, event.latlng.lng, false);
                });
            } else {
                this.setPin(this.tempLat, this.tempLng, true);
            }

            setTimeout(() => {
                this.map && this.map.invalidateSize();
            }, 120);
        },

        setPin(lat, lng, recenter = true) {
            this.tempLat = Number(lat);
            this.tempLng = Number(lng);

            if (this.marker) {
                this.marker.setLatLng([this.tempLat, this.tempLng]);
            }
            if (this.circle) {
                this.circle.setLatLng([this.tempLat, this.tempLng]);
                this.circle.setRadius(Math.max(50, parseInt(this.tempRadius, 10) || 200));
            }
            if (recenter && this.map) {
                this.map.setView([this.tempLat, this.tempLng], Math.max(this.map.getZoom(), 16));
            }
        },

        updateCircleRadius() {
            if (this.circle) {
                this.circle.setRadius(Math.max(50, parseInt(this.tempRadius, 10) || 200));
            }
        },

        useCurrentLocation() {
            if (!navigator.geolocation) {
                this.placeHint = @js(__('hrppn.resources.branch.location_picker.gps_unsupported'));
                return;
            }

            this.locating = true;
            this.placeHint = '';

            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locating = false;
                    this.setPin(pos.coords.latitude, pos.coords.longitude, true);
                    this.placeHint = @js(__('hrppn.resources.branch.location_picker.gps_captured'));
                },
                () => {
                    this.locating = false;
                    this.placeHint = @js(__('hrppn.resources.branch.location_picker.gps_failed'));
                },
                { enableHighAccuracy: true, timeout: 6000 }
            );
        },

        async searchAddress() {
            const q = this.searchQuery.trim();
            if (!q) return;

            this.searching = true;
            this.placeHint = '';

            try {
                const url = `https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=my&q=${encodeURIComponent(q)}`;
                const res = await fetch(url, { signal: AbortSignal.timeout(4000) });
                if (res.ok) {
                    const results = await res.json();
                    if (Array.isArray(results) && results.length > 0) {
                        const hit = results[0];
                        this.setPin(parseFloat(hit.lat), parseFloat(hit.lon), true);
                        this.placeHint = hit.display_name || '';
                    } else {
                        this.placeHint = @js(__('hrppn.resources.branch.location_picker.search_not_found'));
                    }
                }
            } catch (_) {
                this.placeHint = @js(__('hrppn.resources.branch.location_picker.search_failed'));
            } finally {
                this.searching = false;
            }
        }
    }"
    class="rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 dark:border-white/10 dark:bg-white/5"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-sm font-semibold text-slate-800 dark:text-white">
                {{ __('hrppn.resources.branch.location_picker.heading') }}
            </div>
            <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                <template x-if="currentLat() !== null && currentLng() !== null">
                    <span class="font-medium text-emerald-700 dark:text-emerald-400">
                        {{ __('hrppn.resources.branch.location_picker.pin_set') }}:
                        <span x-text="`${currentLat().toFixed(6)}, ${currentLng().toFixed(6)} (${currentRadius()}m)`"></span>
                    </span>
                </template>
                <template x-if="currentLat() === null || currentLng() === null">
                    <span>{{ __('hrppn.resources.branch.location_picker.pin_unset') }}</span>
                </template>
            </div>
        </div>

        <x-filament::button
            type="button"
            color="primary"
            icon="heroicon-o-map-pin"
            x-on:click="openPicker()"
        >
            {{ __('hrppn.resources.branch.location_picker.open_button') }}
        </x-filament::button>
    </div>

    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            x-on:keydown.escape.window="closePicker()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
        >
            <div
                x-on:click.outside="closePicker()"
                class="w-full max-w-3xl overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl dark:border-white/10 dark:bg-slate-900"
            >
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5 dark:border-white/10">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            {{ __('hrppn.resources.branch.location_picker.modal_title') }}
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ __('hrppn.resources.branch.location_picker.modal_subtitle') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        x-on:click="closePicker()"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="space-y-3 p-5">
                    <div class="flex flex-wrap gap-2">
                        <div class="flex flex-1 gap-2 min-w-[220px]">
                            <input
                                type="text"
                                x-model="searchQuery"
                                x-on:keydown.enter.prevent="searchAddress()"
                                placeholder="{{ __('hrppn.resources.branch.location_picker.search_placeholder') }}"
                                class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-2xs focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-slate-800 dark:text-white"
                            />
                            <x-filament::button
                                type="button"
                                color="gray"
                                icon="heroicon-o-magnifying-glass"
                                x-on:click="searchAddress()"
                                x-bind:disabled="searching"
                            >
                                {{ __('hrppn.resources.branch.location_picker.search_button') }}
                            </x-filament::button>
                        </div>

                        <x-filament::button
                            type="button"
                            color="info"
                            icon="heroicon-o-signal"
                            x-on:click="useCurrentLocation()"
                            x-bind:disabled="locating"
                        >
                            {{ __('hrppn.resources.branch.location_picker.use_my_location') }}
                        </x-filament::button>
                    </div>

                    <div x-show="mapError" class="rounded-lg border border-danger-300 bg-danger-50 p-3 text-xs text-danger-700 dark:border-danger-500/30 dark:bg-danger-950/40 dark:text-danger-300" x-text="mapError"></div>

                    <div class="relative">
                        <div x-show="loadingMap" class="flex h-80 items-center justify-center rounded-lg border border-slate-200 bg-slate-100 text-sm text-slate-500 dark:border-white/10 dark:bg-slate-800 dark:text-slate-400">
                            {{ __('hrppn.resources.branch.location_picker.loading_map') }}
                        </div>
                        <div
                            x-show="!loadingMap && !mapError"
                            x-ref="mapContainer"
                            class="h-80 w-full rounded-lg border border-slate-200 dark:border-white/10 sm:h-96"
                        ></div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 px-3.5 py-2.5 text-xs dark:bg-white/5">
                        <div class="space-y-0.5">
                            <div class="font-semibold text-slate-700 dark:text-slate-200">
                                {{ __('hrppn.resources.branch.location_picker.selected_coords') }}:
                                <span class="font-mono text-primary-600 dark:text-sky-400" x-text="tempLat !== null && tempLng !== null ? `${tempLat.toFixed(6)}, ${tempLng.toFixed(6)}` : '-'"></span>
                            </div>
                            <div x-show="placeHint" class="text-slate-500 dark:text-slate-400" x-text="placeHint"></div>
                        </div>

                        <div class="flex items-center gap-2">
                            <label class="text-slate-600 dark:text-slate-300">{{ __('hrppn.resources.branch.fields.geofence_radius_meters') }}:</label>
                            <input
                                type="number"
                                min="50"
                                step="10"
                                x-model.number="tempRadius"
                                x-on:input="updateCircleRadius()"
                                class="w-24 rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 dark:border-white/15 dark:bg-slate-800 dark:text-white"
                            />
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 px-5 py-3.5 dark:border-white/10">
                    <x-filament::button type="button" color="gray" x-on:click="closePicker()">
                        {{ __('hrppn.resources.branch.location_picker.cancel') }}
                    </x-filament::button>
                    <x-filament::button type="button" color="primary" icon="heroicon-o-check" x-on:click="applyLocation()">
                        {{ __('hrppn.resources.branch.location_picker.apply') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    </template>
</div>
