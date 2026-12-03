<?php
return [
    'fields'              => [
        'business_id'    => '비즈니스',
        'store_id'       => '매장',
        'method_code'    => '결제 수단',
        'handler_code'   => '처리 방식',
        'method_name'    => '이름',
        'instruction'    => '안내',
        'is_active'      => '활성',
        'allow_shipping' => '배송 주문에 허용',
        'sort_order'     => '정렬 순서',
    ],
    'enum'                => [
        'method_code'    => ['cash' => '현금', 'bank_transfer' => '계좌 이체', 'promptpay' => 'PromptPay', 'other' => '기타'],
        'handler_code'   => ['instruction' => '안내만 표시', 'promptpay_qr' => 'PromptPay QR 코드'],
        'is_active'      => ['Y' => '활성', 'N' => '비활성'],
        'allow_shipping' => ['Y' => '배송에 허용', 'N' => '매장 픽업만'],
    ],
    'invalidMethod'       => '목록에서 결제 수단을 선택해 주세요.',
    'invalidHandler'      => '목록에서 이 결제의 처리 방식을 선택해 주세요.',
    'handlerMismatch'     => '이 결제 수단은 이 방식으로 처리할 수 없습니다.',
    'instructionRequired' => '고객에게 결제 방법을 안내해 주세요.',
    'invalidSettings'     => '설정을 객체로 보내 주세요.',
    'invalidSetting'      => [
        'promptpay_id' => 'PromptPay ID를 입력해 주세요: 휴대폰 번호(10자리), 주민 또는 세금 ID(13자리), 전자지갑 ID(15자리).',
    ],
];
