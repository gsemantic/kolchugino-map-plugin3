/**
 * assets/js/map.js
 * Основная логика карты на фронтенде.
 * Исправлено: корректная работа с SVG-маркерами, палитрой цветов и дефолтными значениями.
 */
(function ($) {
    'use strict';

    var map = null;
    var markersLayer = null;
    var allObjects = [];
    var originalObjects = [];
    var allCategories = [];
    var currentFilter = [];
    var tileLayer = null;
    var onlineLayer = null;
    var offlineLayer = null;
    var isOffline = false;
    var popupOverlay = null;

    /**
     * Безопасное получение конфигурации маркеров
     */
    function getMarkersConfig() {
        if (window.kolchuginoMapData && window.kolchuginoMapData.markersConfig) {
            return window.kolchuginoMapData.markersConfig;
        }
        // Фоллбэк, если конфиг не передан (для безопасности)
        return {
            icons: {
                'circle': { path: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z' },
                'pin': { path: 'M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z' }
            },
            colors: ['#e74c3c', '#f39c12', '#3498db', '#2ecc71', '#9b59b6', '#1abc9c', '#95a5a6', '#34495e'],
            defaults: { icon: 'pin', color: '0' }
        };
    }

    /**
     * Преобразует индекс или HEX-строку в реальный цвет
     */
    function resolveColor(colorVal) {
        var cfg = getMarkersConfig();
        
        // Если значение пустое, берем глобальный дефолт
        if (!colorVal && colorVal !== '0') {
            colorVal = cfg.defaults.color;
        }

        // Проверяем, является ли значение индексом (числом)
        var idx = parseInt(colorVal, 10);
        if (!isNaN(idx) && cfg.colors && cfg.colors[idx]) {
            return cfg.colors[idx];
        }

        // Проверяем, является ли значение HEX-строкой
        if (typeof colorVal === 'string' && colorVal.indexOf('#') === 0) {
            return colorVal;
        }

        // Если ничего не подошло, возвращаем первый цвет из палитры (красный)
        return cfg.colors[0] || '#e74c3c';
    }

    /**
     * Генерация base64 SVG для маркера
     */
    function getMarkerIconSrc(iconType, colorIndex) {
        var cfg = getMarkersConfig();
        
        if (!iconType) iconType = cfg.defaults.icon || 'pin';
        var icon = cfg.icons[iconType];
        
        // Если запрошенный тип не найден, пробуем pin, затем circle
        if (!icon) icon = cfg.icons['pin'] || cfg.icons['circle'];
        if (!icon) return null;

        var color = resolveColor(colorIndex);
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="' + icon.path + '" fill="' + color + '"/></svg>';
        return 'data:image/svg+xml;base64,' + btoa(svg);
    }

    /**
     * Создание стиля маркера с приоритетами: Объект → Категория → Глобальный дефолт
     */
    function createMarkerIcon(obj) {
        if (!obj) return null;

        var cfg = getMarkersConfig();
        
        // 1. Сначала пробуем взять настройки самого объекта
        var iconType = obj.marker_icon;
        var colorVal = obj.marker_color;

        // 2. Если у объекта пусто, берем из категории
        if (!iconType || iconType === '') {
            if (obj.category_meta && obj.category_meta.icon) {
                iconType = obj.category_meta.icon;
            }
        }
        if (!colorVal && colorVal !== '0') {
            if (obj.category_meta && obj.category_meta.color) {
                colorVal = obj.category_meta.color;
            }
        }

        // 3. Фоллбэк на глобальные дефолты (красный штырь)
        iconType = iconType || cfg.defaults.icon || 'pin';
        colorVal = colorVal || cfg.defaults.color || '0';

        var iconSrc = getMarkerIconSrc(iconType, colorVal);

        if (iconSrc) {
            var anchorY = (iconType === 'pin') ? 1 : 0.5;
            return new ol.style.Style({
                image: new ol.style.Icon({
                    src: iconSrc,
                    scale: 1.2,
                    anchor: [0.5, anchorY],
                    anchorXUnits: 'fraction',
                    anchorYUnits: 'fraction'
                })
            });
        }

        // Fallback: стандартный круг с правильным цветом
        return new ol.style.Style({
            image: new ol.style.Circle({
                radius: 8,
                fill: new ol.style.Fill({ color: resolveColor(colorVal) }),
                stroke: new ol.style.Stroke({ color: '#fff', width: 2 })
            })
        });
    }

    function buildTileUrl(baseUrl) {
        if (!baseUrl) return '';
        baseUrl = baseUrl.replace(/\/+$/, '');
        return /\{z\}[\/\\]?\{x\}[\/\\]?\{y\}(?:\.pbf)?/i.test(baseUrl) ? baseUrl : baseUrl + '/{z}/{x}/{y}.pbf';
    }

    function initMap() {
        if (typeof ol === 'undefined') return;

        var hasTiles = kolchuginoMapData.tilesUrl && kolchuginoMapData.tilesUrl.length > 0;
        var layers = [];

        if (hasTiles) {
            var tileUrl = buildTileUrl(kolchuginoMapData.tilesUrl);
            var tileGrid = ol.tilegrid.createXYZ({
                minZoom: parseInt(kolchuginoMapData.minZoom) || 10,
                maxZoom: parseInt(kolchuginoMapData.maxZoom) || 14,
                tileSize: 512
            });
            offlineLayer = new ol.layer.VectorTile({
                source: new ol.source.VectorTile({
                    format: new ol.format.MVT(),
                    url: tileUrl,
                    tileGrid: tileGrid
                }),
                style: kolchuginoVectorTileStyle,
                zIndex: 0,
                declutter: true,
                visible: true
            });
            onlineLayer = new ol.layer.Tile({
                source: new ol.source.OSM(),
                zIndex: 0,
                visible: false
            });
            layers.push(onlineLayer);
            layers.push(offlineLayer);
            tileLayer = offlineLayer;
            isOffline = true;
        } else {
            onlineLayer = new ol.layer.Tile({
                source: new ol.source.OSM(),
                zIndex: 0,
                visible: true
            });
            layers.push(onlineLayer);
            offlineLayer = null;
            tileLayer = onlineLayer;
            isOffline = false;
        }

        markersLayer = new ol.layer.Vector({
            source: new ol.source.Vector(),
            style: function (feature) {
                var obj = feature.get('featureData');
                if (!obj) obj = feature.getProperties();
                return createMarkerIcon(obj);
            },
            zIndex: 1000
        });
        layers.push(markersLayer);

        var viewConfig = {
            center: ol.proj.fromLonLat([kolchuginoMapData.centerLng, kolchuginoMapData.centerLat]),
            zoom: parseInt(kolchuginoMapData.defaultZoom) || 13,
            minZoom: parseInt(kolchuginoMapData.minZoom) || 10,
            maxZoom: parseInt(kolchuginoMapData.maxZoom) || 15
        };

        map = new ol.Map({
            target: 'kolchugino-map',
            layers: layers,
            view: new ol.View(viewConfig),
            controls: ol.control.defaults.defaults({ attribution: false, rotate: false }).extend([
                new ol.control.ScaleLine({ units: 'metric', bar: false, steps: 1, text: false, minWidth: 80 })
            ])
        });
        window.kolchuginoMap = map;

        if (!document.getElementById('kolchugino-popup')) {
            var popupEl = document.createElement('div');
            popupEl.id = 'kolchugino-popup';
            popupEl.className = 'ol-popup';
            document.getElementById('kolchugino-map').appendChild(popupEl);
        }
        popupOverlay = new ol.Overlay({
            element: document.getElementById('kolchugino-popup'),
            positioning: 'bottom-center',
            stopEvent: false,
            offset: [0, -15]
        });
        map.addOverlay(popupOverlay);

        var popupHoverTimeout, popupLeaveTimeout, currentOpenOverlay = null;
        map.on('pointermove', function (evt) {
            if (evt.dragging) return;
            var feature = map.forEachFeatureAtPixel(evt.pixel, function (f) { return f; });
            clearTimeout(popupHoverTimeout);
            clearTimeout(popupLeaveTimeout);
            if (feature && feature.get('featureData')) {
                popupHoverTimeout = setTimeout(function () {
                    popupOverlay.setPosition(evt.coordinate);
                    popupOverlay.getElement().innerHTML = createPopupContent(feature.get('featureData') || feature.getProperties());
                    $(popupOverlay.getElement()).show().css('pointer-events', 'auto');
                    currentOpenOverlay = popupOverlay;
                }, 300);
            } else {
                if (currentOpenOverlay) {
                    popupLeaveTimeout = setTimeout(function () {
                        if (!$(currentOpenOverlay.getElement()).is(':hover')) {
                            $(currentOpenOverlay.getElement()).hide().css('pointer-events', 'none');
                            currentOpenOverlay = null;
                        }
                    }, 400);
                }
            }
        });
        $(popupOverlay.getElement()).on('mouseenter', function () { clearTimeout(popupLeaveTimeout); })
            .on('mouseleave', function () { $(this).hide().css('pointer-events', 'none'); currentOpenOverlay = null; })
            .on('click', '.popup-closer', function (e) {
                e.stopPropagation();
                $(popupOverlay.getElement()).hide().css('pointer-events', 'none');
                currentOpenOverlay = null;
            });

        loadCategories();
        initEventHandlers();
    }

    function loadCategories() {
        $.ajax({
            url: kolchuginoMapData.ajaxUrl,
            type: 'POST',
            data: { action: 'get_map_categories', nonce: kolchuginoMapData.nonce },
            success: function (response) {
                if (response.success) {
                    allCategories = response.data.categories;
                    renderFilters();
                    renderLegend();
                    handleFilterChange();
                }
            }
        });
    }

    function renderFilters() {
        var container = $('#kolchugino-map-filters-container');
        container.empty();
        var ui = kolchuginoMapData.uiSettings || {};
        var visibleCats = ui.visible_categories || [];
        var defaultCats = ui.default_categories || [];
        var filteredCats = visibleCats.length > 0
            ? allCategories.filter(function (cat) { return visibleCats.indexOf(cat.slug) !== -1; })
            : allCategories;

        var allWrapper = $('<div class="kolchugino-filter-item">');
        var allCheckbox = $('<input type="checkbox" id="filter-all" checked class="kolchugino-filter-checkbox">');
        var allLabel = $('<label for="filter-all" class="kolchugino-filter-label">').text('Все');
        allWrapper.append(allCheckbox).append(allLabel);
        container.append(allWrapper);

        $.each(filteredCats, function (index, category) {
            var id = 'filter-' + category.slug;
            var wrapper = $('<div class="kolchugino-filter-item">');
            var isChecked = defaultCats.length > 0 ? defaultCats.indexOf(category.slug) !== -1 : true;
            var checkbox = $('<input type="checkbox" id="' + id + '" value="' + category.slug + '" class="kolchugino-filter-checkbox">').prop('checked', isChecked);
            var colorBox = $('<span class="filter-color-box">').css('background-color', category.color);
            var label = $('<label for="' + id + '" class="kolchugino-filter-label">').html(colorBox).append(' ' + category.name);
            wrapper.append(checkbox).append(label);
            container.append(wrapper);
            checkbox.on('change', handleFilterChange);
        });
        $('#filter-all').on('change', function () {
            var isChecked = $(this).prop('checked');
            $('.kolchugino-filter-checkbox:not(#filter-all)').prop('checked', isChecked);
            handleFilterChange();
        });
    }

    function handleFilterChange() {
        var activeCategories = [];
        $('.kolchugino-filter-checkbox:not(#filter-all):checked').each(function () { activeCategories.push($(this).val()); });
        $('#filter-all').prop('checked', activeCategories.length === $('#kolchugino-map-filters-container .kolchugino-filter-checkbox:not(#filter-all)').length);
        currentFilter = activeCategories;
        loadObjects();
    }

    function loadObjects() {
        showLoader();
        var catsToSend = Array.isArray(currentFilter) ? currentFilter : [];
        $.ajax({
            url: kolchuginoMapData.ajaxUrl,
            type: 'POST',
            data: { action: 'get_map_objects', nonce: kolchuginoMapData.nonce, categories: catsToSend },
            success: function (response) {
                if (response.success) {
                    allObjects = response.data.objects || [];
                    originalObjects = allObjects.slice();
                    renderMarkers();
                } else {
                    showError(kolchuginoMapData.i18n.error);
                }
            },
            error: function () { showError(kolchuginoMapData.i18n.error); },
            complete: function () { hideLoader(); }
        });
    }

    function renderLegend() {
        var container = $('#kolchugino-map-legend-container');
        container.empty();
        var ui = kolchuginoMapData.uiSettings || {};
        var visibleCats = ui.visible_categories || [];
        var filteredCats = visibleCats.length > 0 ? allCategories.filter(function (c) { return visibleCats.indexOf(c.slug) !== -1; }) : allCategories;
        $.each(filteredCats, function (index, category) {
            var item = $('<div>').addClass('legend-item').html('<span class="legend-icon" style="background-color: ' + category.color + ';"></span>' + category.name);
            container.append(item);
        });
    }

    function renderMarkers(forceFit) {
        if (map) {
            var overlays = map.getOverlays().getArray().slice();
            $.each(overlays, function (i, overlay) {
                if (overlay !== popupOverlay) {
                    map.removeOverlay(overlay);
                }
            });
        }
        if (markersLayer) markersLayer.getSource().clear();
        if (!allObjects || allObjects.length === 0) {
            showNoResults();
            return;
        }
        var allCoords = [];
        var validCount = 0;
        $.each(allObjects, function (index, obj) {
            // Проверяем, что это GeoJSON объект с правильной структурой
            if (!obj || !obj.geometry || !obj.geometry.coordinates) return;
            
            var coordinates = obj.geometry.coordinates;
            var lat = coordinates[1];
            var lng = coordinates[0];
            
            if (isNaN(lat) || isNaN(lng)) return;
            
            var projectedCoords = ol.proj.fromLonLat([lng, lat]);
            allCoords.push(projectedCoords);
            
            var feature = new ol.Feature({
                geometry: new ol.geom.Point(projectedCoords),
                name: (obj.properties && obj.properties.title) || 'Без названия',
                featureData: obj.properties || obj
            });
            markersLayer.getSource().addFeature(feature);
            validCount++;
        });
        var autoFit = typeof kolchuginoMapData.autoFit !== 'undefined' ? kolchuginoMapData.autoFit : true;
        if ((autoFit || forceFit) && allCoords.length > 0) {
            var extent = ol.extent.boundingExtent(allCoords);
            map.getView().fit(extent, {
                size: map.getSize(),
                padding: [50, 50, 50, 50],
                maxZoom: validCount === 1 ? 16 : (parseInt(kolchuginoMapData.defaultZoom) || 18),
                duration: 500,
                easing: ol.easing.easeOut
            });
        } else if (validCount === 0) {
            showNoResults();
        }
    }

    function createPopupContent(obj) {
        // Если obj это GeoJSON feature, берем properties
        var properties = obj;
        if (obj && obj.properties) {
            properties = obj.properties;
        }
        
        if (!properties) {
            return '<div class="kolchugino-popup"><button type="button" class="popup-closer" title="Закрыть">&times;</button><div>Ошибка: нет данных об объекте</div></div>';
        }
        
        var title = properties.title || properties.name || 'Без названия';
        var html = '<div class="kolchugino-popup"><button type="button" class="popup-closer" title="Закрыть">&times;</button><h3>' + escapeHtml(title) + '</h3>';
        
        if (properties.thumbnail) html += '<img src="' + escapeHtml(properties.thumbnail) + '" alt="" class="popup-thumbnail">';
        if (properties.description) html += '<div class="popup-description">' + escapeHtml(properties.description) + '</div>';
        if (properties.excerpt) html += '<div class="popup-excerpt">' + escapeHtml(properties.excerpt) + '</div>';
        
        html += '<div class="popup-meta">';
        if (properties.phone) html += '<div><strong>📞 Тел:</strong> <a href="tel:' + escapeHtml(properties.phone) + '">' + escapeHtml(properties.phone) + '</a></div>';
        if (properties.website) html += '<div><strong>🌐 Сайт:</strong> <a href="' + escapeHtml(properties.website) + '" target="_blank">Перейти</a></div>';
        if (properties.address) html += '<div><strong>📍 Адрес:</strong> ' + escapeHtml(properties.address) + '</div>';
        if (properties.email) html += '<div><strong>✉️ Email:</strong> <a href="mailto:' + escapeHtml(properties.email) + '">' + escapeHtml(properties.email) + '</a></div>';
        if (properties.opening_hours) html += '<div><strong>🕒 Часы:</strong> ' + escapeHtml(properties.opening_hours) + '</div>';
        if (properties.price) html += '<div><strong>💰 Цена:</strong> ' + escapeHtml(properties.price) + '</div>';
        html += '</div></div>';
        return html;
    }

    function initEventHandlers() {
        $('#kolchugino-map-search-btn').on('click', performSearch);
        $('#kolchugino-map-search-input').on('keypress', function (e) { if (e.which === 13) performSearch(); });
        $('#kolchugino-map-print-btn').on('click', function () { window.open('?kolchugino_export=print_pdf', '_blank'); });
        $('#kolchugino-map-offline-btn').on('click', function () {
            var btn = $(this);
            if (!offlineLayer) {
                alert(kolchuginoMapData.i18n.noTiles || 'Оффлайн тайлы не настроены в админке');
                return;
            }
            isOffline = !isOffline;
            btn.toggleClass('active', isOffline);
            offlineLayer.setVisible(isOffline);
            onlineLayer.setVisible(!isOffline);
            map.render();
        });
    }

    function performSearch() {
        var query = $('#kolchugino-map-search-input').val().toLowerCase().trim();
        if (!query) {
            allObjects = originalObjects.slice();
            renderMarkers();
            return;
        }
        allObjects = originalObjects.filter(function (obj) {
            // Получаем properties из GeoJSON объекта
            var properties = obj;
            if (obj && obj.properties) {
                properties = obj.properties;
            }
            
            var inTitle = properties.title && properties.title.toLowerCase().indexOf(query) !== -1;
            var inAddress = properties.address && properties.address.toLowerCase().indexOf(query) !== -1;
            var inDesc = (properties.description && properties.description.toLowerCase().indexOf(query) !== -1) ||
                         (properties.excerpt && properties.excerpt.toLowerCase().indexOf(query) !== -1);
            return inTitle || inAddress || inDesc;
        });
        renderMarkers(true);
    }

    function showLoader() { $('#kolchugino-map-loader').addClass('active'); }
    function hideLoader() { $('#kolchugino-map-loader').removeClass('active'); }
    function showError(message) { alert(message); }
    function showNoResults() {
        if (markersLayer) markersLayer.getSource().clear();
        var loader = $('#kolchugino-map-loader');
        loader.find('p').text(kolchuginoMapData.i18n.noResults || 'Ничего не найдено');
        loader.addClass('active');
        setTimeout(function () {
            loader.removeClass('active');
            loader.find('p').text(kolchuginoMapData.i18n.loading || 'Загрузка карты...');
        }, 2000);
    }
    function escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    $(document).ready(function () { initMap(); });
})(jQuery);
