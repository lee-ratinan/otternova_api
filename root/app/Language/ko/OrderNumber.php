<?php

// App\Controllers\OrderNumbers: how the order numbers of a business look
return [
    'invalidRequest'   => '요청을 읽을 수 없습니다. 페이지를 새로고침한 후 다시 시도해 주세요.',
    'invalidFields'    => '표시된 항목을 수정해 주세요.',
    'loadFailed'       => '주문 번호 설정을 불러오지 못했습니다. 다시 시도해 주세요.',
    'saveFailed'       => '저장하지 못했습니다. 다시 시도해 주세요.',
    'slugRequired'     => '비즈니스를 선택해 주세요.',
    'businessNotFound' => '비즈니스를 찾을 수 없습니다.',
    'managersOnly'     => '이 비즈니스의 주문 번호는 소유자와 매니저만 변경할 수 있습니다.',
    'saved'            => '주문 번호 설정이 저장되었습니다.',
    'order_prefix'     => '접두어는 A부터 Z까지의 문자로 최대 4자까지 가능합니다.',
    'order_date_part'  => '날짜 부분을 선택해 주세요.',
    'order_reset'      => '번호를 다시 시작할 시점을 선택해 주세요.',
    'order_digits'     => '일련번호는 3~6자리여야 합니다.',
    'resetTooOften'    => '번호를 날짜 부분이 표시하는 것보다 자주 다시 시작할 수 없습니다. 매일 초기화하려면 전체 날짜가, 매월 초기화하려면 월이 필요합니다.',
];
