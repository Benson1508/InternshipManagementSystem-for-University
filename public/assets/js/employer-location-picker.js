(function () {
    var mapElement = document.getElementById('employer-location-map');
    if (!mapElement) return;

    var status = document.getElementById('employer-location-map-status');
    var latitudeInput = document.getElementById('latitude');
    var longitudeInput = document.getElementById('longitude');
    var companyNameInput = document.getElementById('company_name');
    var addressInput = document.getElementById('address');
    var searchButton = document.getElementById('employer-location-search');
    var searchResults = document.getElementById('employer-location-search-results');
    if (!window.L) {
        status.textContent = 'The map could not be loaded. Enter the coordinates manually or reload the page.';
    }

    function readCoordinates() {
        var latitudeText = latitudeInput.value.trim();
        var longitudeText = longitudeInput.value.trim();
        if (latitudeText === '' || longitudeText === '') return null;
        var latitude = Number(latitudeText);
        var longitude = Number(longitudeText);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
            || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
            return null;
        }
        return [latitude, longitude];
    }

    var initialCoordinates = readCoordinates();
    var defaultMapCenter = [1.3733, 32.2903];
    var map = null;
    if (window.L) {
        map = L.map(mapElement).setView(initialCoordinates || defaultMapCenter, initialCoordinates ? 16 : 7);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
    }

    var marker = null;
    function updateMarker(coordinates, zoom) {
        if (!map || !coordinates) return;
        if (marker) marker.setLatLng(coordinates);
        else marker = L.marker(coordinates).addTo(map);
        if (zoom) map.setView(coordinates, Math.max(map.getZoom(), 16));
    }
    function selectLocation(result) {
        var latitude = Number(result.lat);
        var longitude = Number(result.lon);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;
        latitudeInput.value = latitude.toFixed(7);
        longitudeInput.value = longitude.toFixed(7);
        updateMarker([latitude, longitude], true);
        if (addressInput && addressInput.value.trim() === '' && result.display_name) {
            addressInput.value = result.display_name;
        }
        status.textContent = 'Location found and selected. Save the employer form to apply it.';
    }

    if (initialCoordinates) {
        updateMarker(initialCoordinates, false);
        if (map) status.textContent = 'Current attendance location. Click the map to move it.';
    }

    if (map) {
        map.on('click', function (event) {
            var latitude = event.latlng.lat;
            var longitude = event.latlng.lng;
            latitudeInput.value = latitude.toFixed(7);
            longitudeInput.value = longitude.toFixed(7);
            updateMarker([latitude, longitude], false);
            status.textContent = 'Location selected. Save the employer form to apply it.';
        });
    }

    if (searchButton && companyNameInput && addressInput && searchResults) {
        var searchInProgress = false;
        var lastSearchAt = 0;
        searchButton.addEventListener('click', function () {
            var searchParts = [companyNameInput.value.trim(), addressInput.value.trim()].filter(Boolean);
            if (!searchParts.length) {
                status.textContent = 'Enter a company name or address before searching.';
                return;
            }
            if (searchInProgress || Date.now() - lastSearchAt < 1000) return;
            searchInProgress = true;
            lastSearchAt = Date.now();
            searchButton.disabled = true;
            searchResults.replaceChildren();
            status.textContent = 'Searching OpenStreetMap for this company...';

            var query = searchParts.join(', ');
            if (!/\buganda\b/i.test(query)) query += ', Uganda';
            var url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5&countrycodes=ug&q='
                + encodeURIComponent(query);

            fetch(url, { headers: { Accept: 'application/json' } })
                .then(function (response) {
                    if (!response.ok) throw new Error('Location search failed with HTTP ' + response.status);
                    return response.json();
                })
                .then(function (results) {
                    if (!Array.isArray(results) || results.length === 0) {
                        status.textContent = 'No matching company location was found. Try adding a more specific address or choose the point on the map.';
                        return;
                    }

                    results.forEach(function (result, index) {
                        var option = document.createElement('button');
                        option.type = 'button';
                        option.className = 'btn btn-sm btn-secondary location-search-result';
                        option.textContent = result.display_name || 'Matching map location';
                        option.addEventListener('click', function () {
                            selectLocation(result);
                        });
                        searchResults.appendChild(option);
                        if (index === 0) selectLocation(result);
                    });
                })
                .catch(function (error) {
                    console.error('Employer location search failed:', error);
                    status.textContent = 'Location search is unavailable. Choose the point on the map or enter coordinates manually.';
                })
                .finally(function () {
                    searchInProgress = false;
                    searchButton.disabled = false;
                });
        });
    }

    [latitudeInput, longitudeInput].forEach(function (input) {
        input.addEventListener('change', function () {
            var coordinates = readCoordinates();
            if (coordinates) {
                updateMarker(coordinates, true);
                status.textContent = 'Coordinates entered. Save the employer form to apply them.';
            } else if (latitudeInput.value.trim() === '' && longitudeInput.value.trim() === '') {
                if (marker) {
                    map.removeLayer(marker);
                    marker = null;
                }
                status.textContent = 'No attendance location is set.';
            } else {
                status.textContent = 'Enter a valid latitude and longitude.';
            }
        });
    });
})();
