<?php
return [
    'fields' => [
        'business_id'         => '비즈니스',
        'client_id'           => '클라이언트',
        'client_status'       => '상태',
        'client_role'         => '역할',
        'is_default_business' => '기본 비즈니스',
        'start_date'          => '시작일',
        'termination_date'    => '종료일',
        'owner_notes'         => '소유자 메모',
    ],
    'enum'   => [
        'client_status'       => ['A' => '활성', 'T' => '종료됨'],
        'client_role'         => ['O' => '소유자', 'M' => '매니저', 'E' => '직원'],
        'is_default_business' => ['Y' => '예', 'N' => '아니요'],
    ],
];
