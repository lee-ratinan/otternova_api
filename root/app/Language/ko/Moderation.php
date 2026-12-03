<?php

/** The Admin app's review and moderation (App\Controllers\ModerationAdmin) */
return [
    'invalidRequest'   => '요청을 읽을 수 없습니다. 페이지를 새로고침한 후 다시 시도해 주세요.',
    'invalidFields'    => '표시된 항목을 확인해 주세요.',
    'invalidSubject'   => '비즈니스, 상품 또는 서비스, 또는 옵션을 선택하세요.',
    'invalidAction'    => '이 대상에는 이 조치를 할 수 없습니다.',
    'invalidReason'    => '사유 중 하나를 선택하세요.',
    'reasonRequired'   => '사유를 선택해 주세요.',
    'messageRequired'  => '비즈니스에 수정할 내용을 알려 주세요.',
    'tooLong'          => '{0}자 이내로 작성해 주세요.',
    'businessNotFound' => '비즈니스를 찾을 수 없습니다.',
    'artifactNotFound' => '상품 또는 서비스를 찾을 수 없습니다.',
    'variantNotFound'  => '옵션을 찾을 수 없습니다.',
    'removedAlready'   => '영구적으로 삭제되어 더 이상 조치할 수 없습니다.',
    'blockedAlready'   => '이미 차단되었습니다.',
    'notBlocked'       => '차단되어 있지 않습니다.',
    'unblockFirst'     => '차단된 상태입니다. 승인하려면 먼저 차단을 해제하세요.',
    'loadFailed'       => '검토 기록을 불러오지 못했습니다. 다시 시도해 주세요.',
    'saveFailed'       => '저장하지 못했습니다. 다시 시도해 주세요.',
    'done'               => [
        'AP' => '승인되었습니다.',
        'FL' => '신고 처리되었으며, 비즈니스에 수정을 요청했습니다.',
        'BL' => '차단되어 마켓플레이스에서 내려갔습니다.',
        'UB' => '차단 해제 및 승인되었습니다.',
        'RM' => '영구적으로 삭제되었습니다.',
    ],
];
