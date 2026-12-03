<?php
return [
    'fields'             => [
        'store_name'             => '매장 이름',
        'store_type'             => '매장 유형',
        'store_timezone'         => '시간대',
        'store_phone_number'     => '전화번호',
        'store_address_line_1'   => '주소 1',
        'store_address_line_2'   => '주소 2',
        'store_city'             => '도시',
        'store_subdivision_code' => '주 / 도',
        'store_postal_code'      => '우편번호',
        'google_maps_url'        => 'Google 지도 링크',
        'receipt_format'         => '영수증 프린터',
        'receipt_footer'         => '영수증 하단 문구',
    ],
    'enum'               => [
        'store_type'     => ['P' => '오프라인 매장', 'O' => '온라인 매장'],
        'receipt_format' => ['58mm' => '감열지 58mm', '80mm' => '감열지 80mm', 'A4' => 'A4 용지'],
    ],
    'invalidSubdivision' => '이 주 또는 도는 비즈니스의 국가에 속하지 않습니다.',
    'invalidTimezone'    => '이 시간대는 비즈니스의 국가에 속하지 않습니다.',
];
