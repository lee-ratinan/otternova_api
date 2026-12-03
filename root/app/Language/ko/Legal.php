<?php

// The Terms of Service and Privacy Policy versions; see App\Controllers\Legal and App\Controllers\LegalAdmin
return [
    'documentNotFound'    => '이 문서를 찾을 수 없습니다.',
    'loadFailed'          => '문서를 불러오지 못했습니다. 다시 시도해 주세요.',
    'versionNotFound'     => '이 버전을 찾을 수 없습니다.',
    'invalidRequest'      => '올바르지 않은 요청입니다.',
    'invalidFields'       => '표시된 항목을 확인해 주세요.',
    'invalidAudience'     => 'Client 앱 또는 마켓플레이스를 선택해 주세요.',
    'invalidType'         => '서비스 약관 또는 개인정보 처리방침을 선택해 주세요.',
    'invalidLabel'        => '문자, 숫자, 점, 대시, 밑줄로 1~32자를 사용하고 문자나 숫자로 시작해 주세요. 예: 2026-12-01.',
    'invalidTime'         => '올바른 날짜와 시간을 입력해 주세요.',
    'timeInPast'          => '새 버전의 시행 시점은 과거일 수 없습니다.',
    'timeNotAfterLatest'  => '새 버전은 가장 최근에 설정된 버전({0} UTC) 이후에 시행되어야 합니다.',
    'invalidReacceptance' => '모든 사용자가 이 버전에 다시 동의해야 하는지 선택해 주세요.',
    'labelTaken'          => '이 문서에는 이미 이 라벨을 가진 버전이 있습니다.',
    'unknownLocale'       => '지원하지 않는 언어입니다.',
    'bodyRequired'        => '문서 본문을 입력해 주세요.',
    'bodyTooLong'         => '본문은 최대 {0}바이트까지 가능합니다.',
    'summaryTooLong'      => '변경 사항 요약은 최대 {0}자까지 입력할 수 있습니다.',
    'englishRequired'     => '모든 버전에는 영어(en-US) 본문이 있어야 합니다.',
    'saveFailed'          => '버전을 저장하지 못했습니다. 다시 시도해 주세요.',
    'published'           => '버전이 게시되었습니다.',
    'cannotCancel'        => '아직 시행되지 않은 버전만 취소할 수 있습니다.',
    'cancelled'           => '버전이 취소되었습니다.',
];
