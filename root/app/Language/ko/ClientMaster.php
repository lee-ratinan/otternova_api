<?php
return [
    'fields' => [
        'auth_id'            => '계정 ID',
        'legal_first_name'   => '법적 이름',
        'legal_middle_name'  => '법적 중간 이름',
        'legal_last_name'    => '법적 성',
        'display_name'       => '표시 이름',
        'national_id_type'   => '신분증 종류',
        'national_id_number' => '신분증 번호',
        'status_message'     => '상태 메시지',
        'status_emoji'       => '상태 이모지',
        'gender'             => '성별',
        'date_of_birth'      => '생년월일',
        'nationality_code'   => '국적',
        'preferred_language' => '선호 언어',
        'bio'                => '소개',
        'marketing_opt_in'   => '마케팅 수신 동의',
        'internal_notes'     => '내부 메모',
    ],
    'enum'   => [
        'national_id_type' => ['N' => '신분증', 'P' => '여권'],
        'gender'           => ['M' => '남성', 'F' => '여성', 'NB' => '논바이너리', 'X' => '기타', 'N' => '밝히고 싶지 않음'],
    ],
];
