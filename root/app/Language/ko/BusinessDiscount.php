<?php
return [
    'fields'             => [
        'business_id'     => '비즈니스',
        'discount_code'   => '코드',
        'description'     => '설명',
        'discount_type'   => '할인 유형',
        'discount_value'  => '할인',
        'applies_to'      => '적용 대상',
        'min_subtotal'    => '최소 소계',
        'max_redemptions' => '최대 사용 횟수',
        'valid_from'      => '시작 일시',
        'expires_at'      => '만료 일시',
        'is_active'       => '활성',
    ],
    'invalidCode'        => '문자, 숫자, 대시, 밑줄로 이루어진 3~30자의 코드를 입력해 주세요. 첫 글자는 문자나 숫자여야 합니다.',
    'invalidValue'       => '0보다 큰 할인 값을 소수점 이하 최대 2자리까지 입력해 주세요.',
    'percentTooHigh'     => '퍼센트 할인은 최대 100까지 가능합니다.',
    'invalidAmount'      => '금액을 소수점 이하 최대 2자리까지 입력해 주세요.',
    'invalidDatetime'    => '날짜와 시간을 입력해 주세요.',
    'expiresBeforeValid' => '할인 만료 일시는 시작 일시 이후여야 합니다.',
    'belowRedeemed'      => '이 할인은 이미 {0}회 사용되었으므로 최대 사용 횟수를 그보다 낮출 수 없습니다.',
];
