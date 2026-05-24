/**
 * assets/js/tile-theme.js
 * Обновленная тема оформления карты:
 * - Границы района: отключены (прозрачные, 0px)
 * - Номера домов: серые (#888888), без обводки
 * - Здания: серая обводка
 * - Вода: сплошной цвет без фактуры
 * - Лес: сплошной цвет #8fcc86 без фактуры крон
 */
window.kolchuginoTileTheme = (function() {
	'use strict';
	return {
		fonts: {
			street: '12px Helvetica Neue, Arial, sans-serif',
			housenumber: 'bold 10px Helvetica Neue, Arial, sans-serif',
			water: '11px Helvetica Neue, Arial, sans-serif',
			park: '11px Helvetica Neue, Arial, sans-serif',
			default: '10px Helvetica Neue, Arial, sans-serif'
		},
		textColors: {
			street: '#333333',
			housenumber: '#888888', // Серый цвет для номеров домов
			water: '#2980b9',
			park: '#0f7a0f',
			default: '#555555'
		},
		textStroke: {
			street: { color: '#ffffff', width: 3 },
			housenumber: { color: 'transparent', width: 0 }, // Без обводки для номеров
			water: { color: '#ffffff', width: 2 },
			park: { color: '#ffffff', width: 2 },
			default: { color: '#ffffff', width: 2 }
		},
		highways: {
			motorway: { color: '#f5f7bf', width: 4.5, z: 500 },
			trunk: { color: '#f5f7bf', width: 4.5, z: 500 },
			primary: { color: '#f5f7bf', width: 3.5, z: 450 },
			secondary: { color: '#f5f7bf', width: 2.5, z: 400 },
			tertiary: { color: '#ffffff', width: 2, z: 350 },
			residential: { color: '#eeeeee', width: 1.5, z: 300 },
			livingstreet: { color: '#eeeeee', width: 1.5, z: 300 },
			unclassified: { color: '#dddddd', width: 1.2, z: 250 },
			service: { color: '#e0e0e0', width: 1, z: 200 },
			track: { color: '#e0e0e0', width: 1, z: 200 },
			path: { color: '#bbbbbb', width: 0.8, dash: [3, 3], z: 150 },
			footway: { color: '#bbbbbb', width: 0.8, dash: [3, 3], z: 150 },
			pedestrian: { color: '#bbbbbb', width: 0.8, dash: [3, 3], z: 150 },
			cycleway: { color: '#bbbbbb', width: 0.8, dash: [3, 3], z: 150 }
		},
		water: {
			fill: '#85c1e9',
			stroke: '#2980b9',
			strokeWidth: 0.8,
			z: 200
		},
		river: {
			color: '#5dade2',
			width: 2,
			z: 55
		},
		stream: {
			color: '#5dade2',
			width: 1.2,
			z: 55
		},
		forest: {
			fill: '#8fcc86',
			z: 20
		},
		boundary: {
			color: 'transparent', // Прозрачный цвет
			width: 0,             // Нулевая ширина отключает линию
			dash: null,
			z: 600
		},
		building: {
			fill: 'rgba(240, 240, 240, 0.9)',
			stroke: '#95a5a6',
			strokeWidth: 1,
			z: 80
		},
		landuse: {
			residential: { fill: 'rgba(189, 195, 199, 0.15)', z: 10 },
			industrial: { fill: 'rgba(127, 140, 141, 0.15)', z: 10 },
			commercial: { fill: 'rgba(127, 140, 141, 0.15)', z: 10 },
			meadow: { fill: 'rgba(241, 196, 15, 0.15)', z: 10 },
			farmland: { fill: 'rgba(241, 196, 15, 0.15)', z: 10 }
		},
		labels: {
			streetRepeat: 250,
			streetOffsetY: -8,
			streetMaxAngle: 0.4,
			housenumberOffsetY: -5
		}
	};
})();
