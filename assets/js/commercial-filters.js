/**
 * assets/js/commercial-filters.js
 * Фильтрация коммерческих объектов для скрытия их названий на карте.
 * Экспортирует: window.kolchuginoCommercialFilters.isCommercial(props)
 */
window.kolchuginoCommercialFilters = (function() {
	'use strict';

	const brandNames = [
		'пятёрочка', 'pyaterochka', 'магнит', 'magnit', 'дикси', 'dixy',
		'перекресток', 'perekrestok', 'ашан', 'auchan', 'лента', 'lenta',
		'dns', 'днс', 'ситилинк', 'citilink', 'м.видео', 'm.video', 'eldorado', 'элдор',
		'сбербанк', 'sberbank', 'совкомбанк', 'sovcombank', 'втб', 'vtb', 'альфа', 'alfa', 'тиькофф', 'tinkoff',
		'газпром', 'gazprom', 'лукойл', 'lukoil', 'роснефть', 'rosneft', 'бп', 'bp', 'шелл', 'shell',
		'почта россии', 'russian post', 'почта', 'сдэк', 'cdek', 'boxberry',
		'домодедово', 'шереметьево', 'внуково', 'аэропорт',
		'кафе', 'cafe', 'ресторан', 'restaurant', 'бар', 'bar', 'паб', 'pub', 'кофейня', 'coffee',
		'аптека', 'pharmacy', 'клиника', 'clinic', 'стоматология', 'dentist', 'врач', 'doctor',
		'отель', 'hotel', 'хостел', 'hostel', 'гостиница', 'мотель', 'motel',
		'банк', 'bank', 'обмен валют', 'bureau_de_change', 'ломбард', 'pawnbroker',
		'парикмахерская', 'hairdresser', 'салон', 'salon', 'ноготки', 'nails', 'барбершоп',
		'фитнес', 'fitness', 'спортзал', 'gym', 'бассейн', 'swimming_pool',
		'кинотеатр', 'cinema', 'театр', 'theatre', 'музей', 'museum', 'выставка',
		'школы', 'школа', 'school', 'вуз', 'university', 'колледж', 'college',
		'детский сад', 'kindergarten', 'садик', 'ясли',
		'больница', 'hospital', 'поликлиника', 'медцентр',
		'мфц', 'mfc', 'госуслуги',
		'магазин', 'shop', 'store', 'торговый центр', 'mall', 'тц', 'тц', 'тм', 'рынок', 'market', 'базар', 'bazaar',
		'автосервис', 'car_repair', 'шиномонтаж', 'car_wash', 'мойка', 'заправка', 'fuel', 'автомойка',
		'аптека', 'optics', 'оптика', 'зоомагазин', 'pet', 'цветы', 'florist', 'букеты',
		'булочная', 'bakery', 'пекарня', 'кондитерская', 'pastry', 'торты',
		'овощи', 'greengrocer', 'мясо', 'butcher', 'алкоголь', 'alcohol', 'wine', 'винный',
		'бытовая техника', 'electronics', 'книги', 'books', 'одежда', 'clothes', 'shoes', 'обувь',
		'ювелирный', 'jewelry', 'часы', 'watches', 'косметика', 'cosmetics', 'парфюмерия',
		'стройматериалы', 'doityourself', 'хозяйственный', 'hardware', 'канцтовары', 'stationery',
		'сувениры', 'gift', 'игрушки', 'toys', 'спорттовары', 'sports',
		'мебель', 'furniture', 'свет', 'lighting', 'сантехника', 'bathroom',
		'посуда', 'houseware', 'текстиль', 'fabric', 'шторы', 'curtains',
		'кожа', 'leather', 'сумки', 'bags', 'аксессуары', 'accessories',
		'телефоны', 'mobile_phone', 'компьютеры', 'computer', 'программы', 'software',
		'видео', 'video', 'аудио', 'hifi', 'радио', 'radio',
		'фото', 'photo', 'химчистка', 'dry_cleaning', 'прачечная', 'laundry',
		'ателье', 'tailor', 'ремонт', 'repair', 'услуги', 'services',
		'нотариус', 'notary', 'юрист', 'lawyer', 'адвокат', 'advocate',
		'страхование', 'insurance', 'недвижимость', 'estate_agent', 'риэлтор',
		'туризм', 'travel_agent', 'визы', 'visa', 'паспорта', 'passport',
		'логотипы', 'logos', 'вывески', 'signage', 'реклама', 'advertising',
		'стоматология', 'dentist', 'врач', 'doctor', 'мед', 'med', 'лаборатория', 'laboratory',
		'ветеринар', 'veterinary', 'вет', 'vet',
		'кредит', 'loan', 'лизинг', 'leasing', 'факторинг', 'factoring',
		'брокер', 'broker', 'дилер', 'dealer', 'дистрибьютор', 'distributor',
		'партнер', 'partner', 'представительство', 'representation', 'филиал', 'branch',
		'центр', 'center', 'клуб', 'club', 'студия', 'studio', 'академия', 'academy',
		'курсы', 'courses', 'обучение', 'training', 'репетитор', 'tutor',
		'аренда', 'rent', 'лизинг', 'lease', 'прокат', 'rental',
		'доставка', 'delivery', 'такси', 'taxi', 'грузоперевозки', 'cargo',
		'упаковка', 'packing', 'коробки', 'boxes', 'пакеты', 'bags',
		'печать', 'print', 'типография', 'typography', 'копир', 'copier',
		'калькулятор', 'calculator', 'бухгалтерия', 'accounting', 'аудит', 'audit',
		'консалтинг', 'consulting', 'менеджмент', 'management', 'управление',
		'логистика', 'logistics', 'склад', 'warehouse', 'хранение', 'storage',
		'охрана', 'security', 'защита', 'protection', 'сигнализация', 'alarm',
		'уборка', 'cleaning', 'клининг', 'cleaning_service', 'мойка окон',
		'дизайн', 'design', 'интерьер', 'interior', 'архитектура', 'architecture',
		'строительство', 'construction', 'ремонт квартир', 'renovation',
		'электрика', 'electric', 'электрик', 'plumber', 'сантехник',
		'газ', 'gas', 'отопление', 'heating', 'вентиляция', 'ventilation',
		'кондиционеры', 'air_conditioning', 'холод', 'cold',
		'лифты', 'elevator', 'эскалаторы', 'escalator',
		'окна', 'windows', 'двери', 'doors', 'замки', 'locks',
		'крыши', 'roof', 'фасады', 'facade', 'утепление', 'insulation',
		'ландшафт', 'landscape', 'озеленение', 'greening', 'сад', 'garden',
		'бассейны', 'pools', 'спа', 'spa', 'сауна', 'sauna', 'баня', 'banya',
		'массаж', 'massage', 'косметолог', 'cosmetologist', 'эстетика', 'aesthetics',
		'тату', 'tattoo', 'пирсинг', 'piercing',
		'фотостудия', 'photo_studio', 'видеосъемка', 'video_shooting',
		'организация праздников', 'events', 'аниматоры', 'animators',
		'кейтеринг', 'catering', 'банкет', 'banquet', 'корпоратив',
		'свадьба', 'wedding', 'юбилей', 'jubilee', 'день рождения', 'birthday',
		'подарки', 'gifts', 'сувениры', 'souvenirs', 'открытки', 'cards',
		'цветы', 'flowers', 'растения', 'plants', 'семена', 'seeds',
		'удобрения', 'fertilizers', 'грунт', 'soil', 'инструменты', 'tools',
		'садовая техника', 'garden_equipment', 'газонокосилки', 'mowers',
		'рыбалка', 'fishing', 'охота', 'hunting', 'туризм', 'tourism',
		'кемпинг', 'camping', 'походы', 'hiking', 'альпинизм', 'climbing',
		'дайвинг', 'diving', 'серфинг', 'surfing', 'велосипеды', 'bicycles',
		'самокаты', 'scooters', 'ролики', 'rollers', 'лыжи', 'ski', 'сноуборд', 'snowboard',
		'коньки', 'skates', 'хоккей', 'hockey', 'футбол', 'football',
		'баскетбол', 'basketball', 'волейбол', 'volleyball', 'теннис', 'tennis',
		'гольф', 'golf', 'боулинг', 'bowling', 'бильярд', 'billiard',
		'караоке', 'karaoke', 'дискотека', 'disco', 'ночной клуб', 'night_club',
		'казино', 'casino', 'букмекер', 'bookmaker', 'лотерея', 'lottery',
		'игровые автоматы', 'slots', 'квесты', 'quests', 'квест-румы', 'escape_room',
		'аттракционы', 'attractions', 'аквапарк', 'water_park', 'зоопарк', 'zoo',
		'дельфинарий', 'dolphinarium', 'океанариум', 'oceanarium',
		'планетарий', 'planetarium', 'обсерватория', 'observatory',
		'цирк', 'circus', 'театр кукол', 'puppet_theatre',
		'музей', 'museum', 'галерея', 'gallery', 'выставка', 'exhibition',
		'библиотека', 'library', 'архив', 'archive', 'музей-заповедник',
		'храм', 'temple', 'церковь', 'church', 'собор', 'cathedral',
		'мечеть', 'mosque', 'синагога', 'synagogue', 'пагода', 'pagoda',
		'часовня', 'chapel', 'монастырь', 'monastery', 'скит', 'hermitage',
		'кладбище', 'cemetery', 'мемориал', 'memorial', 'памятник', 'monument',
		'музей-усадьба', 'manor', 'замок', 'castle', 'крепость', 'fortress',
		'музей-заповедник', 'reserve', 'национальный парк', 'national_park',
		'заказник', 'sanctuary', 'ботанический сад', 'botanical_garden',
		'зоопарк', 'zoo', 'птичник', 'aviary', 'вольер', 'enclosure'
	];

	const allowedAmenity = [
		'townhall', 'library', 'place_of_worship', 'fire_station', 'police',
		'post_office', 'courthouse', 'embassy', 'social_facility', 'community_centre',
		'bench', 'drinking_water', 'waste_basket', 'waste_disposal', 'recycling',
		'vending_machine', 'toilets', 'shelter', 'fountain', 'grave_yard',
		'prison', 'parking', 'bicycle_parking', 'motorcycle_parking',
		'bus_station', 'taxi', 'ferry_terminal'
	];

	const allowedLeisure = [
		'park', 'nature_reserve', 'garden', 'playground', 'sports_centre',
		'stadium', 'pitch', 'track', 'ice_rink', 'dog_park', 'firepit',
		'picnic_table', 'slipway', 'water_park'
	];

	const allowedTourism = [
		'museum', 'artwork', 'viewpoint', 'information', 'attraction',
		'archaeological_site', 'memorial', 'zoo', 'theme_park', 'aquarium',
		'gallery', 'monument'
	];

	const allowedBuilding = [
		'apartments', 'house', 'residential', 'school', 'hospital', 'church',
		'public', 'government', 'library', 'university', 'college', 'terrace',
		'civic', 'kindergarten', 'fire_station', 'police', 'courthouse',
		'monastery', 'temple', 'mosque', 'synagogue'
	];

	function isCommercial(p) {
		if (!p || !p.name) return false;

		// 1. Жесткие маркеры бизнеса
		if (p.shop !== undefined && p.shop !== 'no') return true;
		if (p.office !== undefined) return true;
		if (p.craft !== undefined) return true;
		if (p.advertising !== undefined) return true;
		if (p.industrial !== undefined) return true;
		if (p.commercial !== undefined) return true;
		if (p.retail !== undefined) return true;
		if (p.brand !== undefined) return true;
		if (p['brand:wikidata'] !== undefined) return true;
		if (p.operator !== undefined) return true;
		if (p.network !== undefined) return true;

		// 2. Черный список по имени
		const nameLower = (p.name || '').toLowerCase();
		for (let i = 0; i < brandNames.length; i++) {
			if (nameLower.indexOf(brandNames[i]) !== -1) return true;
		}

		// 3-6. Белые списки
		if (p.amenity && allowedAmenity.indexOf(p.amenity) === -1) return true;
		if (p.leisure && allowedLeisure.indexOf(p.leisure) === -1) return true;
		if (p.tourism && allowedTourism.indexOf(p.tourism) === -1) return true;
		if (p.building && allowedBuilding.indexOf(p.building) === -1) return true;

		// 7. landuse
		if (p.landuse === 'commercial' || p.landuse === 'retail') return true;

		return false;
	}

	return { isCommercial };
})();
