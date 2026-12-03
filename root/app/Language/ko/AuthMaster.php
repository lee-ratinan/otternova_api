<?php
return [
    'fields' => [
        'uid'              => 'UID',
        'email_address'    => '이메일 주소',
        'telephone_number' => '전화번호',
        'password_hash'    => '해시된 비밀번호',
        'password_expiry'  => '비밀번호 만료일',
        'full_name'        => '이름',
        'avatar_path'      => '프로필 사진',
        'otp_mode'         => 'OTP 방식',
        'account_status'   => '계정 상태',
        'account_type'     => '계정 유형',
        'admin_notes'      => '관리자 메모',
    ],
    'enum'   => [
        'otp_mode'       => ['E' => '이메일', 'T' => 'SMS', 'X' => '없음'],
        'account_status' => ['P' => '대기 중', 'A' => '활성', 'B' => '차단됨', 'S' => '정지됨'],
        'account_type'   => ['S' => '스태프', 'C' => '클라이언트'],
    ],
];
