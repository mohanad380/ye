/**
 * ============================================================
 * Yemen Medical Directory — Map Utilities (Leaflet + OSM)
 * ============================================================
 * Shared helpers for interactive map pages and location pickers.
 */

const YMDMap = (function () {
    'use strict';

    /* ── SVG marker icons ─────────────────────────────────── */
    function _icon(color, fa) {
        return L.divIcon({
            className: 'ymd-marker',
            html: `<div style="
                background:${color};
                width:38px;height:38px;border-radius:50%;
                display:flex;align-items:center;justify-content:center;
                color:#fff;font-size:16px;
                box-shadow:0 3px 14px ${color}66;
                border:3px solid #fff;
            "><i class="fas ${fa}"></i></div>`,
            iconSize: [38, 38],
            iconAnchor: [19, 38],
            popupAnchor: [0, -40],
        });
    }

    const icons = {
        hospital:  _icon('#0ea5e9', 'fa-hospital'),
        doctor:    _icon('#8b5cf6', 'fa-user-doctor'),
        user:      _icon('#22c55e', 'fa-circle-dot'),
        pharmacy:  _icon('#f59e0b', 'fa-pills'),
    };

    /* ── Popup builder ─────────────────────────────────────── */
    function popupHTML(item) {
        const stars = '★'.repeat(Math.round(item.rating || 0)) + '☆'.repeat(5 - Math.round(item.rating || 0));
        const distKm = item.distance ? parseFloat(item.distance).toFixed(1) + ' كم' : '';
        const badge = item.entity_type === 'hospital'
            ? '<span style="background:#0ea5e9;color:#fff;padding:2px 8px;border-radius:99px;font-size:10px;font-weight:800">منشأة طبية</span>'
            : '<span style="background:#8b5cf6;color:#fff;padding:2px 8px;border-radius:99px;font-size:10px;font-weight:800">طبيب</span>';

        return `
        <div style="direction:rtl;font-family:Cairo,Tajawal,sans-serif;min-width:240px;max-width:300px" class="ymd-popup-container">
            <div style="display:flex;gap:10px;align-items:start">
                <img src="${item.image}" style="width:54px;height:54px;border-radius:14px;object-fit:cover;border:2px solid #e2e8f0" class="ymd-popup-img" onerror="this.style.display='none'">
                <div style="flex:1;min-width:0">
                    <div style="display:flex;align-items:center;gap:6px;margin-bottom:2px">${badge}</div>
                    <h4 style="font-weight:800;font-size:14px;margin:2px 0;" class="ymd-popup-title">${item.name || ''}</h4>
                    ${item.specialty ? '<p style="font-size:11px;margin:0" class="ymd-popup-subtitle">'+item.specialty+'</p>' : ''}
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;margin-top:8px;padding-top:8px;border-top:1px solid #f1f5f9;font-size:11px;" class="ymd-popup-meta">
                <span style="color:#f59e0b;letter-spacing:-1px">${stars}</span>
                <span>(${item.reviews_count || 0})</span>
                ${distKm ? '<span style="margin-right:auto;background:#f0fdf4;color:#16a34a;padding:1px 8px;border-radius:99px;font-weight:700" class="ymd-popup-dist"><i class="fas fa-route"></i> '+distKm+'</span>' : ''}
            </div>
            ${item.address ? '<p style="font-size:11px;margin:6px 0 0" class="ymd-popup-subtitle"><i class="fas fa-map-pin" style="color:#ef4444;margin-left:4px"></i>'+item.address+'</p>' : ''}
            <a href="${item.url || '#'}" style="display:block;text-align:center;margin-top:10px;padding:8px;background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;border-radius:12px;text-decoration:none;font-size:12px;font-weight:800">
                <i class="fas fa-calendar-check" style="margin-left:4px"></i> عرض التفاصيل / حجز موعد
            </a>
        </div>`;
    }

    /* ── Init a base map ─────────────────────────────────────── */
    function initMap(containerId, options) {
        const defaults = { lat: 15.3694, lng: 44.1910, zoom: 7 };
        const cfg = Object.assign({}, defaults, options);

        const map = L.map(containerId, {
            zoomControl: false,
        }).setView([cfg.lat, cfg.lng], cfg.zoom);

        // Custom zoom position (top-left for RTL)
        L.control.zoom({ position: 'topleft' }).addTo(map);

        // Tile layer — OpenStreetMap
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 19,
        }).addTo(map);

        return map;
    }

    /* ── Geolocate user ─────────────────────────────────────── */
    function geolocate(map, callback) {
        if (!navigator.geolocation) {
            if (callback) callback(null);
            return;
        }
        navigator.geolocation.getCurrentPosition(
            function (pos) {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                map.setView([lat, lng], 14);
                if (callback) callback({ lat, lng });
            },
            function () {
                if (callback) callback(null);
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    }

    /* ── Search API ────────────────────────────────────────── */
    async function search(lat, lng, radius, type) {
        const url = `${window.SITE_ROOT}/api/map_search.php?latitude=${lat}&longitude=${lng}&radius=${radius || 50}&type=${type || 'all'}`;
        try {
            const res = await fetch(url);
            const json = await res.json();
            return json.status ? json.data : { doctors: [], hospitals: [] };
        } catch (e) {
            console.error('Map search error', e);
            return { doctors: [], hospitals: [] };
        }
    }

    /* ── Plot results on map ───────────────────────────────── */
    function plotResults(map, data, layerGroup) {
        if (layerGroup) layerGroup.clearLayers();
        const group = layerGroup || L.layerGroup().addTo(map);

        (data.hospitals || []).forEach(function (item) {
            if (!item.latitude || !item.longitude) return;
            const m = L.marker([item.latitude, item.longitude], { icon: icons.hospital });
            m.bindPopup(popupHTML(item), { maxWidth: 320, className: 'ymd-popup' });
            group.addLayer(m);
        });

        (data.doctors || []).forEach(function (item) {
            if (!item.latitude || !item.longitude) return;
            const m = L.marker([item.latitude, item.longitude], { icon: icons.doctor });
            m.bindPopup(popupHTML(item), { maxWidth: 320, className: 'ymd-popup' });
            group.addLayer(m);
        });

        return group;
    }

    /* ── Public API ───────────────────────────────────────── */
    return {
        icons,
        initMap,
        geolocate,
        search,
        plotResults,
        popupHTML,
    };
})();
