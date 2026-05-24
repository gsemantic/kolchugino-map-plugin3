jQuery(document).ready(function($) {
const mapContainer = document.getElementById('kolchugino-bulk-map');
const popupContainer = document.getElementById('kolchugino-bulk-popup');
if (!mapContainer) return;
let map, markersSource, popupOverlay, modifyInteraction;
const featuresMap = new Map();
let currentFeature = null;
let isCreateMode = false;
let tempCreateMarker = null;
// Новые переменные для фильтрации
let allCategories = [];
let currentFilter = [];

// Инициализация карты
function initMap() {
    if (typeof ol === 'undefined') return;
    const view = new ol.View({
        center: ol.proj.fromLonLat([bulkEditorData.centerLng, bulkEditorData.centerLat]),
        zoom: bulkEditorData.defaultZoom,
        minZoom: 1,
        maxZoom: 19
    });
    const tileLayer = new ol.layer.Tile({ source: new ol.source.OSM() });
    markersSource = new ol.source.Vector();
    const vectorLayer = new ol.layer.Vector({
        source: markersSource,
        style: feature => createMarkerStyle(feature)
    });
    map = new ol.Map({
        target: 'kolchugino-bulk-map',
        layers: [tileLayer, vectorLayer],
        view: view,
        controls: ol.control.defaults.defaults({ attribution: false })
    });
    popupOverlay = new ol.Overlay({
        element: popupContainer,
        positioning: 'bottom-center',
        stopEvent: true,
        offset: [0, -20]
    });
    map.addOverlay(popupOverlay);
    modifyInteraction = new ol.interaction.Modify({ source: markersSource });
    map.addInteraction(modifyInteraction);
    // === FIX: Полная синхронизация при перетаскивании ===
    modifyInteraction.on('modifyend', e => {
        // Берем измененную фичу напрямую из события OL
        const modifiedFeature = e.features.getArray()[0];
        if (!modifiedFeature) return;

        // Обновляем глобальную ссылку
        currentFeature = modifiedFeature;
        const coords = ol.proj.toLonLat(modifiedFeature.getGeometry().getCoordinates());

        // 1. Явно сохраняем координаты в свойства фичи
        modifiedFeature.set('lat', coords[1]);
        modifiedFeature.set('lng', coords[0]);

        // 2. Обновляем скрытые поля формы
        $('#bulk-post-id').val(modifiedFeature.get('id') || '0');
        $('#bulk-lat').val(coords[1].toFixed(6));
        $('#bulk-lng').val(coords[0].toFixed(6));

        // 3. КРИТИЧНО: Если попап открыт, синхронизируем свойства фичи с текущими значениями полей.
        // Это предотвращает потерю данных, если пользователь ввел текст, а затем сдвинул маркер.
        if ($('#kolchugino-bulk-popup').is(':visible')) {
            const title = $('#bulk-title').val();
            const category = $('#bulk-category').val();
            const address = $('#bulk-address').val();
            const phone = $('#bulk-phone').val();

            modifiedFeature.set('title', title);
            modifiedFeature.set('category', category);
            modifiedFeature.set('address', address);
            modifiedFeature.set('phone', phone);
        }
    });
    map.on('singleclick', evt => {
        const feature = map.forEachFeatureAtPixel(evt.pixel, f => f);
        if (feature) {
            currentFeature = feature;
            openPopup(feature, evt.coordinate);
        } else if (isCreateMode) {
            const coords = ol.proj.toLonLat(evt.coordinate);
            createTempMarker(evt.coordinate, coords[0], coords[1]);
            openPopup(tempCreateMarker, evt.coordinate, true);
        }
    });
    // Загружаем сначала категории, затем объекты
    loadCategories();
}

// Улучшенная функция создания стиля маркера
function createMarkerStyle(feature) {
    const iconType = feature.get('icon') || 'circle';
    const color = feature.get('color') || '#e74c3c';
    const isTemp = feature.get('isTemp');
    const opacity = isTemp ? 0.7 : 1;

    let path;
    // Пути SVG из markers-config.php
    if (iconType === 'pin') {
        path = 'M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z';
    } else if (iconType === 'star') {
        path = 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z';
    } else {
        // Default circle
        path = 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z';
    }

    // Если иконка круг, используем тег circle, иначе path
    let svgContent;
    if (iconType === 'circle') {
        svgContent = `<circle cx="16" cy="16" r="12" fill="${color}" stroke="#fff" stroke-width="3" opacity="${opacity}"/>`;
    } else {
        svgContent = `<path d="${path}" fill="${color}" stroke="#fff" stroke-width="2" opacity="${opacity}"/>`;
    }
    
    if (isTemp) {
        svgContent += '<text x="16" y="20" text-anchor="middle" font-size="12" fill="white">+</text>';
    }

    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32">${svgContent}</svg>`;
    
    return new ol.style.Style({
        image: new ol.style.Icon({ src: 'data:image/svg+xml;base64,' + btoa(svg), anchor: [0.5, 0.5] })
    });
}

function loadCategories() {
    $.ajax({
        url: bulkEditorData.ajaxUrl,
        type: 'POST',
        data: {
            action: 'get_map_categories',
            nonce: bulkEditorData.mapNonce
        },
        success: function(response) {
            if (response.success) {
                allCategories = response.data.categories;
                renderBulkFilters();
            }
        }
    });
}

function renderBulkFilters() {
    const container = $('#kolchugino-bulk-filters-container');
    // Оставляем чекбокс "Все", удаляем старые категории
    container.find('.kolchugino-filter-item:not(:first-child)').remove();
    $.each(allCategories, function(index, category) {
        const id = 'bulk-filter-' + category.slug;
        const wrapper = $('<div class="kolchugino-filter-item">');
        const checkbox = $('<input type="checkbox" id="' + id + '" value="' + category.slug + '" checked class="kolchugino-filter-checkbox">');
        const colorBox = $('<span class="filter-color-box">').css('background-color', category.color);
        const label = $('<label for="' + id + '" class="kolchugino-filter-label">').html(colorBox).append(' ' + category.name);
        wrapper.append(checkbox).append(label);
        container.append(wrapper);
        checkbox.on('change', handleBulkFilterChange);
    });
    $('#bulk-filter-all').on('change', function() {
        const isChecked = $(this).prop('checked');
        $('.kolchugino-filter-checkbox:not(#bulk-filter-all)').prop('checked', isChecked);
        handleBulkFilterChange();
    });

    // ИСПРАВЛЕНИЕ: Принудительно загружаем данные после отрисовки фильтров
    handleBulkFilterChange();
}

function handleBulkFilterChange() {
    currentFilter = [];
    $('.kolchugino-filter-checkbox:not(#bulk-filter-all):checked').each(function() {
        currentFilter.push($(this).val());
    });
    $('#bulk-filter-all').prop('checked', currentFilter.length === allCategories.length);
    loadData();
}

function loadData() {
    const catsToSend = Array.isArray(currentFilter) ? currentFilter : [];
    $.ajax({
        url: bulkEditorData.ajaxUrl,
        type: 'POST',
        data: {
            action: 'kolchugino_bulk_load_objects',
            nonce: bulkEditorData.nonce,
            categories: catsToSend
        },
        success: res => {
            if (res.success) {
                // Очищаем маркеры (кроме временного, если он есть)
                markersSource.clear();
                if (tempCreateMarker) {
                    markersSource.addFeature(tempCreateMarker);
                }
                featuresMap.clear();
                res.data.objects.forEach(addMarker);
                
                // === FIX: Обновляем ссылку на currentFeature после перезагрузки данных ===
                if (currentFeature && currentFeature.get('id')) {
                    const updatedFeature = featuresMap.get(currentFeature.get('id'));
                    if (updatedFeature) {
                        currentFeature = updatedFeature;
                    }
                }
                // ================================================================
            }
        }
    });
}

function populateCategorySelect() {
    const sel = $('#bulk-category').empty();
    sel.append('<option value="">— Не выбрана —</option>');
    allCategories.forEach(cat => sel.append(`<option value="${cat.slug}">${cat.name}</option>`));
}

function addMarker(obj) {
    const geom = new ol.geom.Point(ol.proj.fromLonLat([obj.lng, obj.lat]));
    const feature = new ol.Feature({
        geometry: geom,
        id: obj.id, title: obj.title, lat: obj.lat, lng: obj.lng,
        phone: obj.phone, address: obj.address, category: obj.category,
        icon: obj.icon, color: obj.color, isTemp: false
    });
    markersSource.addFeature(feature);
    featuresMap.set(obj.id, feature);
}

function createTempMarker(coordinate, lng, lat) {
    if (tempCreateMarker) markersSource.removeFeature(tempCreateMarker);
    tempCreateMarker = new ol.Feature({
        geometry: new ol.geom.Point(coordinate),
        id: 0, title: '', lat: lat, lng: lng,
        phone: '', address: '', category: '',
        icon: 'circle', color: '#3498db', isTemp: true
    });
    markersSource.addFeature(tempCreateMarker);
    currentFeature = tempCreateMarker;
}

function openPopup(feature, coordinate, isNew = false) {
    closePopup(); // Закрываем предыдущий
    currentFeature = feature; // Фиксируем ссылку на текущий маркер
    
    popupContainer.style.display = 'block';
    popupOverlay.setPosition(coordinate);
    
    const id = feature.get('id');
    $('#bulk-post-id').val(id || '0');
    
    // Безопасное чтение свойств с fallback на пустую строку
    $('#bulk-title').val(feature.get('title') || '');
    $('#bulk-address').val(feature.get('address') || '');
    $('#bulk-phone').val(feature.get('phone') || '');
    
    $('#bulk-lat').val((feature.get('lat') || 0).toFixed(6));
    $('#bulk-lng').val((feature.get('lng') || 0).toFixed(6));
    
    $('#bulk-error-msg').hide();
    populateCategorySelect(); // Сначала строим список опций
    $('#bulk-category').val(feature.get('category') || ''); // Потом устанавливаем значение

    if (isNew || id === 0 || id === undefined) {
        isCreateMode = false;
        updateModeUI();
        $('#popup-title').text('Новый объект');
        $('#save-btn-text').text(bulkEditorData.i18n.save_new);
        $('#bulk-delete-btn').hide();
        $('#bulk-title').focus();
    } else {
        $('#popup-title').text('Редактирование: ' + (feature.get('title') || 'Без названия'));
        $('#save-btn-text').text(bulkEditorData.i18n.save_update);
        $('#bulk-delete-btn').show();
    }
    
    // === FIX: Sync marker style with category on open ===
    $('#bulk-category').off('change.kolchugino').on('change.kolchugino', function() {
        const slug = $(this).val();
        const cat = allCategories.find(c => c.slug === slug);
        if (cat && currentFeature) {
            currentFeature.set('icon', cat.icon || 'circle');
            currentFeature.set('color', cat.color || '#e74c3c');
            currentFeature.changed(); // Force style refresh
        }
    });
    // ✅ Обновляем стиль маркера при открытии попапа, даже если категория пустая
    $('#bulk-category').trigger('change.kolchugino');
}

function closePopup() {
    popupContainer.style.display = 'none';
    currentFeature = null;
    $('#bulk-post-id').val('0');
}

$('#bulk-toggle-mode').on('click', function() {
    isCreateMode = !isCreateMode;
    updateModeUI();
    mapContainer.style.cursor = isCreateMode ? 'crosshair' : 'default';
    $('#bulk-mode-status').text(isCreateMode ? bulkEditorData.i18n.mode_create : bulkEditorData.i18n.mode_edit);
});

function updateModeUI() {
    const btn = $('#bulk-toggle-mode');
    if (isCreateMode) {
        btn.removeClass('button-primary').addClass('button-secondary');
        $('#bulk-mode-label').text('Отменить создание');
    } else {
        btn.removeClass('button-secondary').addClass('button-primary');
        $('#bulk-mode-label').html('<span class="dashicons dashicons-plus-alt2" style="vertical-align:text-bottom; margin-right:5px;"></span> ' + bulkEditorData.i18n.save_new.replace('Создать', 'Добавить объект'));
    }
}

$('#bulk-edit-form').on('submit', function(e) {
    e.preventDefault();
    const $btn = $('#bulk-save-btn');
    const $msg = $('#bulk-error-msg');
    $msg.hide();
    const title = $('#bulk-title').val().trim();
    const lat = $('#bulk-lat').val();
    const lng = $('#bulk-lng').val();
    if (!title) { $msg.text('Заполните название').show(); return; }
    if (!lat || !lng) { $msg.text('Укажите координаты (кликните на карту или перетащите маркер)').show(); return; }
    $btn.prop('disabled', true).text('Сохранение...');

    // Получаем текущие значения иконки/цвета из фичи, чтобы не сбрасывать их
    const currentIcon = currentFeature.get('icon') || 'circle';
    const currentColor = currentFeature.get('color') || '#e74c3c';

    $.ajax({
        url: bulkEditorData.ajaxUrl,
        type: 'POST',
        data: {
            action: 'kolchugino_bulk_action', nonce: bulkEditorData.nonce,
            post_id: $('#bulk-post-id').val(), title: title,
            address: $('#bulk-address').val(), phone: $('#bulk-phone').val(),
            category: $('#bulk-category').val(), lat: lat, lng: lng,
            // ИСПРАВЛЕНИЕ: Не отправляем жестко заданные значения, если их нет в форме.
            // Сервер сам решит, сохранить старые или использовать дефолтные.
            // Но если нужно передать текущие, чтобы сервер точно их знал:
            icon: currentIcon, 
            color: currentColor
        },
        success: res => {
            if (res.success) {
                if (res.data.action === 'created') {
                    currentFeature.set('id', res.data.id);
                    currentFeature.set('isTemp', false);
                    
                    // === НОВОЕ: Синхронизируем свойства фичи с данными формы ===
                    const title = $('#bulk-title').val().trim();
                    const address = $('#bulk-address').val();
                    const phone = $('#bulk-phone').val();
                    const category = $('#bulk-category').val();
                    // Иконка и цвет уже взяты выше в currentIcon/currentColor
                    
                    currentFeature.set('title', title);
                    currentFeature.set('address', address);
                    currentFeature.set('phone', phone);
                    currentFeature.set('category', category);
                    currentFeature.set('icon', currentIcon);
                    currentFeature.set('color', currentColor);
                    // ============================================================
                    
                    currentFeature.changed(); // OpenLayers style update trigger
                    featuresMap.set(res.data.id, currentFeature);
                    tempCreateMarker = null;
                    
                    // ✅ ДОБАВИТЬ:
                    isCreateMode = false;
                    updateModeUI();
                    mapContainer.style.cursor = 'default';
                    $('#bulk-mode-status').text(bulkEditorData.i18n.mode_edit);
                }
                alert('✅ Объект успешно сохранён!');
                closePopup();

                // === FIX: Preserve filter state & force map refresh ===
                const currentCheckedCats = [];
                $('.kolchugino-filter-checkbox:not(#bulk-filter-all):checked').each(function() {
                    currentCheckedCats.push($(this).val());
                });

                // Reload without resetting filter UI
                markersSource.clear();
                featuresMap.clear();
                // Re-add temp if exists
                if (tempCreateMarker) markersSource.addFeature(tempCreateMarker);

                // Re-fetch filtered objects
                $.ajax({
                    url: bulkEditorData.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'kolchugino_bulk_load_objects',
                        nonce: bulkEditorData.nonce,
                        categories: currentCheckedCats
                    },
                    success: function(response) {
                        if (response.success) {
                            response.data.objects.forEach(addMarker);
                            map.render(); // Force OL redraw
                            
                            // === FIX: Обновляем ссылку на currentFeature после перезагрузки данных ===
                            if (currentFeature && currentFeature.get('id')) {
                                const updatedFeature = featuresMap.get(currentFeature.get('id'));
                                if (updatedFeature) {
                                    currentFeature = updatedFeature;
                                }
                            }
                            // ================================================================
                        }
                    }
                });
            } else {
                $msg.text('❌ ' + (res.data || 'Ошибка сервера')).show();
            }
        },
        complete: () => $btn.prop('disabled', false).text($('#save-btn-text').text())
    });
});

$('#popup-close').on('click', closePopup);
$('#bulk-delete-btn').on('click', function() {
    if (!currentFeature || currentFeature.get('id') == 0) return;
    if (confirm('Удалить этот объект из базы данных?')) {
        const postId = currentFeature.get('id');
        
        // AJAX-запрос на удаление из БД
        $.ajax({
            url: bulkEditorData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'kolchugino_bulk_action',
                nonce: bulkEditorData.nonce,
                post_id: postId,
                delete: true
            },
            success: function(res) {
                if (res.success) {
                    markersSource.removeFeature(currentFeature);
                    featuresMap.delete(postId);
                    alert('✅ Объект успешно удалён!');
                } else {
                    alert('❌ Ошибка удаления: ' + (res.data || 'Неизвестная ошибка'));
                }
            },
            error: function() {
                alert('❌ Ошибка соединения с сервером');
            },
            complete: function() {
                closePopup();
                loadData();
            }
        });
    }
});
initMap();
});
