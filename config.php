<?php
/**
 * Настройки сайта «Фабрика окон». Всё, что меняется чаще всего, собрано здесь:
 * название, домен, контакты, ориентиры цен и меню.
 *
 * ВАЖНО перед публикацией:
 *  1. email, юр. данные (legal_*) — заполнить данными новой компании.
 *  2. prices — ориентиры взяты с k-o.kz, проверить и утвердить.
 */
return [
    'brand'       => 'Фабрика окон',
    'brand_legal' => '',                               // TODO: ТОО / ИП «…», БИН — нужно для /rekvizity/ и оферты
    'base_url'    => 'https://fabrikaokon.kz',         // домен сайта: от него строятся canonical, sitemap.xml и robots.txt
    'lang'        => 'ru',
    'city'        => 'Алматы',
    'city_in'     => 'в Алматы',
    'region'      => 'Алматинская область',
    'country'     => 'KZ',

    // Контакты — как на k-o.kz (актуальная версия: один офис и один номер).
    'phone'       => '+7 (702) 010-27-27',
    'phone_raw'   => '+77020102727',
    'whatsapp'    => '77023252025',
    'whatsapp_text' => 'Здравствуйте! Хочу рассчитать стоимость окон.',
    'email'       => 'info@k-o.kz',                    // TODO: почта на домене новой компании
    'address'     => 'ул. Габдуллина, 177 (угол ул. Нурлы жол)',
    'address_short' => 'ул. Габдуллина, 177',
    'postal'      => '',
    'hours'       => 'Пн–Пт 8:00–18:00, Сб 9:00–15:00, Вс — выходной',
    'hours_short' => 'Пн–Пт 8–18, Сб 9–15',
    'hours_schema'=> ['Mo-Fr 08:00-18:00', 'Sa 09:00-15:00'],
    'utc_offset'  => 5,                                // часовой пояс офиса (Алматы, UTC+5): по нему форма считает, когда перезвоним
    'callback'    => '',                               // что обещать после заявки в рабочее время, например «в течение 15 минут»; пусто — «сегодня до 18:00» по графику
    'map_url'     => 'https://go.2gis.com/e6xq9b',
    'map_yandex'  => 'https://yandex.kz/maps/?text=%D1%83%D0%BB%D0%B8%D1%86%D0%B0%20%D0%93%D0%B0%D0%B1%D0%B4%D1%83%D0%BB%D0%BB%D0%B8%D0%BD%D0%B0%20177%2C%20%D0%90%D0%BB%D0%BC%D0%B0%D1%82%D1%8B&z=17',

    // Куда отправлять заявки с форм (api/lead.php). Пусто — заявки только пишутся в data/leads.csv.
    'lead_email'     => '',
    'telegram_token' => '',
    'telegram_chat'  => '',

    // CRM prosale.kz: адрес, на который уходит каждая заявка (POST из api/lead.php, см. src/crm.php). Задаётся только здесь.
    // Адрес секретный, а репозиторий публичный, поэтому в файле он пустой: настоящий вписан в админке,
    // «Настройки → Заявки», и лежит на сервере. Если в CRM адрес сменят, поменять его нужно там же, в одном поле.
    'crm_webhook'    => '',
    // Подпись заявок в CRM: с неё начинается название формы и ею заканчивается текст каждой заявки,
    // чтобы менеджер сразу видел, с какого сайта она пришла. Пусто — без подписи.
    'crm_label'      => 'fabrikaokon',

    // Яндекс Метрика: номер счётчика. Код ставится в начало <head> всех страниц сайта (в админку не попадает).
    // Сменить номер или убрать счётчик можно и без правки файла: админка, SEO → «Коды и счётчики».
    'metrika'        => '115107257',

    // Условия, которые повторяются по всему сайту (взяты с k-o.kz, проверить).
    'terms' => [
        'warranty'   => 'до 10 лет',
        'service'    => '2 года бесплатного сервиса',
        'lead_pvc'   => 'от 5 рабочих дней',
        'lead_alu'   => 'от 15 рабочих дней',
        'lead_wood'  => 'около 50 дней',
        'lead_woodalu' => 'около 60 дней',
        'installment'=> 'рассрочка 0% на 12 или 24 месяца',
    ],

    // Ориентиры цен, ₸ за м² изделия. Источник — тексты k-o.kz. ПРОВЕРИТЬ перед публикацией.
    'prices' => [
        'pvc'          => 25000,   // Smart Pro 60
        'smart-pro-60' => 25000,
        'rehau-blitz'  => 32000,
        'smart-termo-70' => 36000, // допущение: между Blitz и премиум-линейкой
        'rehau-geneo'  => 55000,   // допущение
        'alu-cold'     => 25000,
        'alu-warm'     => 35000,
        'alu-slide'    => 40000,
        'alu-facade'   => 42000,
        'woodalu'      => 250000,
        'install'      => 10000,   // монтаж стандартного окна, ₸ за изделие
    ],

    // Главное меню: [название, адрес, [подпункты [название, адрес, подпись]]]
    'menu' => [
        ['Окна', '/plastikovye-okna/', [
            ['Пластиковые окна', '/plastikovye-okna/', 'Rehau и Smart, от 5 дней'],
            ['Алюминиевые окна', '/alyuminievye-okna/', 'SkyProf, Aluform, Alude, Therminal'],
            ['Деревянные окна', '/derevyannye-okna/', 'Дуб, ясень, лиственница, кедр'],
            ['Дерево-алюминиевые', '/derevo-alyuminievye-okna/', 'Дерево внутри, алюминий снаружи'],
            ['Алюмо-деревянные', '/alyumo-derevyannye-okna/', 'Системы Aluwood'],
            ['Панорамные окна', '/panoramnyye-okna/', 'Остекление в пол'],
            ['Стеклопакеты', '/steklopakety/', 'Одно- и двухкамерные'],
            ['Раздвижные окна', '/razdvizhnye-okna/', 'Для балконов, веранд и комнат'],
            ['Нестандартные окна', '/nestandartnye-okna/', 'Арки, круги, трапеции, эркеры'],
            ['Бренды профиля', '/brendy/', 'Rehau, Smart, Salamander, SkyProf'],
        ]],
        ['Остекление', '/osteklenie/', [
            ['Квартиры', '/osteklenie/osteklenie-kvartir/', 'Замена окон под ключ'],
            ['Балконы и лоджии', '/osteklenie/osteklenie-balkonov/', 'Тёплое и холодное'],
            ['Коттеджи и дома', '/osteklenie-kottedzhey/', 'Комплексно по проекту'],
            ['Веранды и террасы', '/osteklenie/osteklenie-terras/', 'Раздвижные и складные системы'],
            ['Безрамное остекление', '/bezramnoe-osteklenie/', 'Система Miro'],
            ['Зимние сады', '/osteklenie/osteklenie-zimnikh-sadov/', 'Тёплый алюминий'],
            ['Фасады и витражи', '/fasadnoe-osteklenie/', 'Стоечно-ригельные системы'],
            ['Входные группы', '/fasady/steklyannye-vkhodnye-gruppy/', 'Для ЖК, магазинов, офисов'],
        ]],
        ['Двери и перегородки', '/alyuminievye-dveri/', [
            ['Алюминиевые двери', '/alyuminievye-dveri/', 'Входные и межкомнатные'],
            ['Раздвижные двери', '/razdvizhnye-dveri/', 'Порталы на террасу'],
            ['Двери-гармошка', '/razdvizhnye-dveri/skladnye-dveri-garmoshka/', 'Складные системы'],
            ['Автоматические двери', '/avtomaticheskie-dveri/', 'С приводом и датчиками'],
            ['Офисные перегородки', '/ofisnye-peregorodki/', 'Алюминий и стекло'],
            ['LOFT-перегородки', '/ofisnye-peregorodki/peregorodki-loft/', 'Для квартир и студий'],
            ['Душевые перегородки', '/ofisnye-peregorodki/dushevye-peregorodki/', 'Закалённое стекло'],
            ['Стеклянные перегородки', '/ofisnye-peregorodki/steklyannye-peregorodki/', 'Для офиса и дома'],
        ]],
        ['Цены', '/ceny/', []],
        ['Услуги', '/uslugi/', [
            ['Бесплатный замер', '/uslugi/zamer-okon/', 'Инженер приедет в удобное время'],
            ['Монтаж', '/uslugi/montazh-okon/', 'По ГОСТ, со своими бригадами'],
            ['Доставка и самовывоз', '/uslugi/dostavka-okon/', 'По Алматы и области'],
            ['Рассрочка и оплата', '/uslugi/rassrochka/', '0% на 12 или 24 месяца'],
            ['Гарантия и сервис', '/uslugi/garantiynoe-obsluzhivanie-okon/', 'До 10 лет'],
            ['Аксессуары', '/komplektuyushchie/', 'Откосы, подоконники, сетки'],
            ['Калькулятор', '/kalkulyator/', 'Предварительный расчёт онлайн'],
            ['Исследование микроклимата', '/uslugi/issledovanie-mikroklimata/', 'Подбор окон по замерам'],
        ]],
        ['О компании', '/o-kompanii/', [
            ['О компании', '/o-kompanii/', ''],
            ['Производство', '/proizvodstvo/', ''],
            ['Наши работы', '/proekty/', ''],
            ['Отзывы', '/otzyvy/', ''],
            ['Полезное', '/blog/', ''],
            ['География работ', '/goroda/', ''],
            ['Вакансии', '/vakansii/', ''],
            ['Контакты', '/kontakty/', ''],
        ]],
    ],

    // Колонки подвала: заголовок => [адреса страниц]
    'footer' => [
        'Окна' => ['/plastikovye-okna/', '/alyuminievye-okna/', '/derevyannye-okna/', '/derevo-alyuminievye-okna/', '/alyumo-derevyannye-okna/', '/panoramnyye-okna/', '/nestandartnye-okna/', '/steklopakety/'],
        'Остекление' => ['/osteklenie/osteklenie-kvartir/', '/osteklenie/osteklenie-balkonov/', '/osteklenie-kottedzhey/', '/osteklenie/osteklenie-terras/', '/bezramnoe-osteklenie/', '/fasadnoe-osteklenie/', '/goroda/'],
        'Двери и перегородки' => ['/alyuminievye-dveri/', '/razdvizhnye-dveri/', '/razdvizhnye-dveri/skladnye-dveri-garmoshka/', '/avtomaticheskie-dveri/', '/ofisnye-peregorodki/', '/ofisnye-peregorodki/peregorodki-loft/', '/komplektuyushchie/'],
        'Клиентам' => ['/ceny/', '/kalkulyator/', '/uslugi/zamer-okon/', '/uslugi/montazh-okon/', '/uslugi/dostavka-okon/', '/uslugi/rassrochka/', '/uslugi/garantiynoe-obsluzhivanie-okon/', '/voprosy-i-otvety/'],
        'Компания' => ['/o-kompanii/', '/proizvodstvo/', '/proekty/', '/otzyvy/', '/blog/', '/vakansii/', '/rekvizity/', '/kontakty/'],
    ],
];
