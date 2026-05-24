/**
 * assets/js/tile-styles.js
 * Стилизация векторных тайлов (MVT)
 * - Фильтр коммерции вынесен в kolchuginoCommercialFilters
 * - Устранено дублирование номеров домов (declutterMode)
 */
function kolchuginoVectorTileStyle(feature, resolution) {
	'use strict';
	var theme = window.kolchuginoTileTheme;
	if (!theme) {
		return null;
	}
	var props = feature.getProperties();
	var styles = [];

	// === ИСПОЛЬЗУЕМ ВНЕШНИЙ ФИЛЬТР ===
	function isCommercial(p) {
		if (window.kolchuginoCommercialFilters && typeof window.kolchuginoCommercialFilters.isCommercial === 'function') {
			return window.kolchuginoCommercialFilters.isCommercial(p);
		}
		return false;
	}

	// === ОТЛАДОЧНОЕ ЛОГИРОВАНИЕ (исправлен синтаксис console.log) ===
	if (props.name && !window._debugLoggedNames) {
		window._debugLoggedNames = {};
	}
	if (props.name && !window._debugLoggedNames[props.name]) {
		var isSuspicious = false;
		if (props.shop || props.amenity || props.brand || props.office || props.leisure === 'commercial') {
			isSuspicious = true;
		}
		var suspiciousWords = ['магазин', 'кафе', 'аптека', 'банк', 'офис', 'центр', 'студия', 'клуб'];
		var nameLower = (props.name || '').toLowerCase();
		for (var i = 0; i < suspiciousWords.length; i++) {
			if (nameLower.indexOf(suspiciousWords[i]) !== -1) {
				isSuspicious = true;
				break;
			}
		}
		if (isSuspicious) {
			console.log('Suspicious commercial object passed filter:', {
				name: props.name,
				amenity: props.amenity,
				shop: props.shop,
				leisure: props.leisure,
				tourism: props.tourism,
				building: props.building,
				brand: props.brand
			});
			window._debugLoggedNames[props.name] = true;
		}
	}

	// ===============================
	// Пороги появления текста
	var showStreets = resolution <= 15.0;
	var showHousenumbers = resolution <= 5.0;

	// --- ДОРОГИ ---
	if (props.highway) {
		var hw = theme.highways[props.highway] || { color: '#cccccc', width: 1, z: 100 };
		styles.push(new ol.style.Style({
			stroke: new ol.style.Stroke({ color: hw.color, width: hw.width, lineDash: hw.dash || null }),
			zIndex: hw.z
		}));
		if (showStreets && props.name) {
			styles.push(new ol.style.Style({
				text: new ol.style.Text({
					text: props.name,
					font: theme.fonts.street,
					fill: new ol.style.Fill({ color: theme.textColors.street }),
					stroke: new ol.style.Stroke(theme.textStroke.street),
					placement: 'line',
					maxAngle: theme.labels.streetMaxAngle,
					overflow: true,
					repeat: theme.labels.streetRepeat,
					offsetY: theme.labels.streetOffsetY
				}),
				zIndex: 1000
			}));
		}
		return styles.length ? styles : null;
	}

	// --- ВОДОЕМЫ ---
	if (props.natural === 'water' || props.waterway === 'riverbank' || props.landuse === 'reservoir' || props.landuse === 'basin') {
		styles.push(new ol.style.Style({
			fill: new ol.style.Fill({ color: theme.water.fill }),
			stroke: new ol.style.Stroke({ color: theme.water.stroke, width: theme.water.strokeWidth }),
			zIndex: theme.water.z
		}));
		if (props.name) {
			styles.push(new ol.style.Style({
				text: new ol.style.Text({
					text: props.name,
					font: theme.fonts.water,
					fill: new ol.style.Fill({ color: theme.textColors.water }),
					stroke: new ol.style.Stroke(theme.textStroke.water),
					placement: 'point'
				}),
				zIndex: 1000
			}));
		}
		return styles.length ? styles : null;
	}

	// --- РЕКИ / РУЧЬИ ---
	if (props.waterway && props.waterway !== 'riverbank') {
		var rw = props.waterway === 'river' ? theme.river : theme.stream;
		styles.push(new ol.style.Style({
			stroke: new ol.style.Stroke({ color: rw.color, width: rw.width }),
			zIndex: rw.z
		}));
		if (props.name) {
			styles.push(new ol.style.Style({
				text: new ol.style.Text({
					text: props.name,
					font: theme.fonts.water,
					fill: new ol.style.Fill({ color: theme.textColors.water }),
					stroke: new ol.style.Stroke(theme.textStroke.water),
					placement: 'line',
					maxAngle: 0.5,
					overflow: true
				}),
				zIndex: 1000
			}));
		}
		return styles.length ? styles : null;
	}

	// --- ЛЕСА / ПАРКИ ---
	if (props.natural === 'wood' || props.landuse === 'forest' || props.landuse === 'park' || props.leisure === 'park') {
		styles.push(new ol.style.Style({
			fill: new ol.style.Fill({ color: theme.forest.fill }),
			zIndex: theme.forest.z
		}));
		if (props.name) {
			styles.push(new ol.style.Style({
				text: new ol.style.Text({
					text: props.name,
					font: theme.fonts.park,
					fill: new ol.style.Fill({ color: theme.textColors.park }),
					stroke: new ol.style.Stroke(theme.textStroke.park),
					placement: 'point'
				}),
				zIndex: 1000
			}));
		}
		return styles.length ? styles : null;
	}

	// --- ГРАНИЦЫ ---
	if (props.boundary && props.adminlevel) {
		styles.push(new ol.style.Style({
			stroke: new ol.style.Stroke({
				color: theme.boundary.color,
				width: theme.boundary.width,
				lineDash: theme.boundary.dash
			}),
			zIndex: theme.boundary.z
		}));
		return styles.length ? styles : null;
	}

	// --- ЗДАНИЯ ---
	if (props.building) {
		styles.push(new ol.style.Style({
			fill: new ol.style.Fill({ color: theme.building.fill }),
			stroke: new ol.style.Stroke({ color: theme.building.stroke, width: theme.building.strokeWidth }),
			zIndex: theme.building.z
		}));
		// Номера домов
		if (showHousenumbers && props['addr:housenumber']) {
			styles.push(new ol.style.Style({
				text: new ol.style.Text({
					text: props['addr:housenumber'],
					font: theme.fonts.housenumber,
					fill: new ol.style.Fill({ color: theme.textColors.housenumber }),
					stroke: new ol.style.Stroke(theme.textStroke.housenumber),
					placement: 'point',
					offsetY: theme.labels.housenumberOffsetY,
					overflow: false,
					declutterMode: 'declutter' // Исправляет дублирование на стыках тайлов
				}),
				zIndex: 1000
			}));
		}
		return styles.length ? styles : null;
	}

	// --- ЗЕМЛЕПОЛЬЗОВАНИЕ ---
	if (props.landuse && theme.landuse[props.landuse]) {
		var lu = theme.landuse[props.landuse];
		styles.push(new ol.style.Style({ fill: new ol.style.Fill({ color: lu.fill }), zIndex: lu.z }));
		return styles.length ? styles : null;
	}

	// --- ТЕКСТ ПО УМОЛЧАНИЮ (POI) ---
	if (props.name) {
		// ПРОВЕРКА НА КОММЕРЦИЮ
		if (isCommercial(props)) {
			return styles.length ? styles : null;
		}
		styles.push(new ol.style.Style({
			text: new ol.style.Text({
				text: props.name,
				font: theme.fonts.default,
				fill: new ol.style.Fill({ color: theme.textColors.default }),
				stroke: new ol.style.Stroke(theme.textStroke.default),
				placement: 'point'
			}),
			zIndex: 1000
		}));
	}
	return styles.length ? styles : null;
}
