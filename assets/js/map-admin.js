(function($) {
'use strict';
// Безопасное чтение конфига
const cfg = window.kolchuginoMapData?.markersConfig || { icons: {}, colors: [] };
var adminMap = null;
var marker = null;
var vectorSource = null;
var popupOverlay = null;
var popupElement = null;

/**
 * Генерирует base64 SVG для маркера на основе конфига
 * ИСПРАВЛЕНИЕ: Корректная обработка цвета (индекс или HEX)
 */
function createIconSVG(iconType, colorIndex) {
    const icon = cfg.icons?.[iconType] || cfg.icons?.circle;
    if (!icon) return null;
    
    let color;
    // Проверяем, является ли colorIndex индексом массива цветов
    if (cfg.colors && colorIndex in cfg.colors) {
        color = cfg.colors[colorIndex];
    } 
    // Проверяем, является ли colorIndex HEX-строкой
    else if (typeof colorIndex === 'string' && colorIndex.startsWith('#')) {
        color = colorIndex;
    } 
    // Фоллбэк на первый цвет или дефолтный красный
    else {
        color = cfg.colors?.[0] || '#e74c3c';
    }

    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="${icon.path}" fill="${color}"/></svg>`;
    return 'data:image/svg+xml;base64,' + btoa(svg);
}

function vectorTileStyle(feature) {
    const props = feature.getProperties();
    if (props.highway) {
        // ... (оставляем ваш код стилей дорог без изменений)
        let color = '#cccccc', width = 1, lineDash = null, z = 100;
        switch(props.highway) {
        case 'motorway': case 'trunk': color = '#e74c3c'; width = 4.5; z = 500; break;
        case 'primary': color = '#e67e22'; width = 3.5; z = 450; break;
        case 'secondary': color = '#f39c12'; width = 2.5; z = 400; break;
        case 'tertiary': color = '#ffffff'; width = 2; z = 350; break;
        case 'residential': case 'living_street': color = '#eeeeee'; width = 1.5; z = 300; break;
        case 'unclassified': color = '#dddddd'; width = 1.2; z = 250; break;
        case 'service': case 'track': color = '#e0e0e0'; width = 1; z = 200; break;
        case 'path': case 'footway': case 'pedestrian': case 'cycleway': color = '#bbbbbb'; width = 0.8; lineDash = [3,3]; z = 150; break;
        }
        return new ol.style.Style({ stroke: new ol.style.Stroke({color, width, lineDash}), zIndex: z });
    }
    // ... (оставляем ваши стили воды, лесов, зданий без изменений для краткости)
    // В реальном файле вставьте остальной код из вашего vectorTileStyle
    if (props.building) return new ol.style.Style({ fill: new ol.style.Fill({color:'rgba(240,240,240,0.9)'}), stroke: new ol.style.Stroke({color:'#95a5a6', width:1}), zIndex:80 });
    return null;
}

function initAdminMap() {
    if (typeof ol === 'undefined') return;
    const centerLat = kolchuginoMapData?.centerLat || 56.294425;
    const centerLng = kolchuginoMapData?.centerLng || 39.375751;
    const mapContainer = document.getElementById('kolchugino-map-admin');
    if (!mapContainer) return;
    var tileSource;
    const hasTiles = kolchuginoMapData?.tilesUrl && kolchuginoMapData.tilesUrl.length > 0;
    if (hasTiles) {
        let tilesUrl = kolchuginoMapData.tilesUrl;
        if (tilesUrl.slice(-1) !== '/') tilesUrl += '/';
        tileSource = new ol.source.VectorTile({
            format: new ol.format.MVT(),
            url: tilesUrl + '{z}/{x}/{y}.pbf',
            minZoom: parseInt(kolchuginoMapData.minZoom) || 10,
            maxZoom: parseInt(kolchuginoMapData.maxZoom) || 14
        });
    } else {
        tileSource = new ol.source.OSM();
    }
    const tileLayer = hasTiles ? new ol.layer.VectorTile({ source: tileSource, style: vectorTileStyle, zIndex: 0 }) : new ol.layer.Tile({ source: tileSource, zIndex: 0 });
    vectorSource = new ol.source.Vector();
    const vectorLayer = new ol.layer.Vector({
        source: vectorSource,
        style: function(feature) {
            const icon = feature.get('icon') || 'circle';
            // Передаем сырое значение цвета (индекс или строку), createIconSVG разберется
            const colorVal = feature.get('color'); 
            return new ol.style.Style({
                image: new ol.style.Icon({
                    src: createIconSVG(icon, colorVal),
                    scale: 1.2,
                    anchor: [0.5, 1],
                    anchorXUnits: 'fraction',
                    anchorYUnits: 'fraction'
                })
            });
        }
    });
    adminMap = new ol.Map({
        target: 'kolchugino-map-admin',
        layers: [tileLayer, vectorLayer],
        view: new ol.View({ center: ol.proj.fromLonLat([centerLng, centerLat]), zoom: 13 }),
        controls: ol.control.defaults.defaults({ attribution: false }).extend([new ol.control.ScaleLine()])
    });
    popupElement = document.createElement('div');
    popupElement.className = 'ol-admin-popup';
    popupElement.style.cssText = 'background: #fff; border: 1px solid #ccc; padding: 5px; border-radius: 4px; box-shadow: 0 2px 6px rgba(0,0,0,0.3); pointer-events: none; opacity: 0; transition: opacity 0.2s; z-index: 1000;';
    popupOverlay = new ol.Overlay({ element: popupElement, positioning: 'bottom-center', offset: [0, -15], stopEvent: false });
    adminMap.addOverlay(popupOverlay);

    function buildAdminPopupHTML(p) {
        let html = `<div style="font-family: sans-serif; font-size: 12px; max-width: 240px; line-height: 1.4;"><strong style="display:block; margin-bottom:6px; font-size:13px;">${p.title || 'Без названия'}</strong>`;
        if (p.thumbnail) html += `<img src="${p.thumbnail}" style="width:100%; max-height:100px; object-fit:cover; border-radius:4px; margin-bottom:6px;">`;
        if (p.description) html += `<div style="margin-bottom:6px; color:#444; max-height:60px; overflow:hidden;">${p.description.substring(0,100)}</div>`;
        if (p.phone) html += `<div style="margin-bottom:2px;">📞 <a href="tel:${p.phone}" style="color:#2271b1;">${p.phone}</a></div>`;
        return html + '</div>';
    }

    adminMap.on('pointermove', function(evt) {
        const feature = adminMap.forEachFeatureAtPixel(evt.pixel, f => f);
        if (feature) {
            const props = feature.getProperties();
            popupElement.innerHTML = buildAdminPopupHTML(props);
            popupElement.style.opacity = '1';
            popupOverlay.setPosition(evt.coordinate);
        } else {
            popupElement.style.opacity = '0';
        }
    });

    // Инициализация маркера при наличии координат
    const latInput = document.getElementById('map_lat');
    const lngInput = document.getElementById('map_lng');
    const iconInput = document.getElementById('_map_marker_icon');
    const colorInput = document.getElementById('_map_marker_color');
    
    // Исправление: считываем корректные дефолтные значения, если поля пусты
    const savedIcon = iconInput?.value || 'circle';
    const savedColor = colorInput?.value || '0'; // '0' - индекс первого цвета

    if (latInput && lngInput && latInput.value && lngInput.value) {
        const lat = parseFloat(latInput.value);
        const lng = parseFloat(lngInput.value);
        if (!isNaN(lat) && !isNaN(lng)) {
            const props = kolchuginoMapData.existingData || {};
            marker = new ol.Feature({
                geometry: new ol.geom.Point(ol.proj.fromLonLat([lng, lat])),
                title: props.title || 'Новый объект',
                phone: props.phone || '',
                description: props.description || '',
                thumbnail: props.thumbnail || '',
                icon: savedIcon,
                color: savedColor
            });
            vectorSource.addFeature(marker);
        }
    }

    // Клик по карте
    adminMap.on('singleclick', function(evt) {
        const coords = evt.coordinate;
        const lonLat = ol.proj.toLonLat(coords);
        document.getElementById('map_lat').value = lonLat[1];
        document.getElementById('map_lng').value = lonLat[0];
        addMarker(lonLat[1], lonLat[0]);
        getAddressFromCoordinates(lonLat[1], lonLat[0]);
        const latVis = document.getElementById('map_lat_input');
        const lngVis = document.getElementById('map_lng_input');
        if (latVis && lngVis) {
            latVis.value = lonLat[1].toFixed(6);
            lngVis.value = lonLat[0].toFixed(6);
        }
    });

    // Обновление маркера при ручном вводе координат
    if (latInput) latInput.addEventListener('input', function() { updateMarkerFromInputs(); });
    if (lngInput) lngInput.addEventListener('input', function() { updateMarkerFromInputs(); });
    function updateMarkerFromInputs() {
        const lat = parseFloat(document.getElementById('map_lat')?.value || 0);
        const lng = parseFloat(document.getElementById('map_lng')?.value || 0);
        if (!isNaN(lat) && !isNaN(lng)) addMarker(lat, lng);
    }

    // Обработчик выбора иконки
    $('#marker-selector').on('click', '.marker-option', function() {
        const icon = $(this).data('icon');
        const colorIdx = $('#marker-color-select').val();
        iconInput.value = icon;
        colorInput.value = colorIdx;
        updateAdminMarkerStyle(icon, colorIdx);
    });

    // Обработчик выбора цвета
    $('#marker-color-select').on('change', function() {
        const colorIdx = $(this).val();
        const icon = iconInput.value || 'circle';
        colorInput.value = colorIdx;
        updateAdminMarkerStyle(icon, colorIdx);
    });

    // Обновление свойств маркера при вводе в поля
    jQuery('#map_phone, #map_email, #map_website, #title, #excerpt').on('input', updateMarkerProperties);
}

function addMarker(lat, lng) {
    const coords = ol.proj.fromLonLat([lng, lat]);
    if (marker) vectorSource.removeFeature(marker);
    const props = kolchuginoMapData.existingData || {};
    const icon = document.getElementById('_map_marker_icon')?.value || 'circle';
    const color = document.getElementById('_map_marker_color')?.value || '0';
    marker = new ol.Feature({
        geometry: new ol.geom.Point(coords),
        title: props.title || 'Новый объект',
        phone: props.phone || '',
        description: props.description || '',
        thumbnail: props.thumbnail || '',
        icon: icon,
        color: color
    });
    vectorSource.addFeature(marker);
    adminMap.getView().animate({ center: coords, zoom: 15 });
}

function updateAdminMarkerStyle(icon, colorIdx) {
    if (!marker || !vectorSource) return;
    const src = createIconSVG(icon, colorIdx);
    if (!src) return;
    marker.setStyle(new ol.style.Style({
        image: new ol.style.Icon({ src, scale: 1.2, anchor: [0.5, 1], anchorXUnits: 'fraction', anchorYUnits: 'fraction' })
    }));
}

function updateMarkerProperties() {
    if (!marker) return;
    marker.set('title', jQuery('#title').val() || 'Новый объект');
    marker.set('phone', jQuery('#map_phone').val());
    marker.set('description', jQuery('#excerpt').val() || jQuery('#map_description').val() || '');
}

function getAddressFromCoordinates(lat, lng) {
    const addressInput = document.getElementById('map_address');
    if (!addressInput) return;
    addressInput.value = 'Получение адреса...';
    addressInput.disabled = true;
    const formData = new FormData();
    formData.append('action', 'reverse_geocode');
    formData.append('nonce', kolchuginoMapData.nonce);
    formData.append('lat', lat);
    formData.append('lng', lng);
    fetch(kolchuginoMapData.ajaxUrl, { method: 'POST', body: formData })
        .then(res => res.json()).then(data => {
            if (data.success) addressInput.value = data.data.address;
            else addressInput.value = 'Ошибка при получении адреса';
        }).catch(() => { addressInput.value = 'Ошибка'; })
        .finally(() => { addressInput.disabled = false; });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAdminMap);
} else {
    initAdminMap();
}
})(jQuery);
