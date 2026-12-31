<?php
// Subject and body of each EmailService::TYPE_* email; {placeholders} come from the $data passed to send()
return [
    // Text around the content in Views/email/template-v1.php; company_address is left out of the footer while it is empty
    'template' => [
        'closing_message'     => '궁금한 점이 있으면 고객 지원팀에 문의해 주세요.',
        'best_regards'        => '감사합니다.',
        'team_name'           => 'OtterNova 팀',
        'company_name'        => 'OtterNova',
        'company_address'     => '##/## Thanon Song Prapha, Khwaeng Don Mueang, Khet Don Mueang, Bangkok, 10210 THAILAND',
        'contact_support'     => '고객 지원 문의',
        'privacy_policy'      => '개인정보 처리방침',
        'all_rights_reserved' => 'All rights reserved.',
        'button_fallback'     => '버튼이 작동하지 않으면 아래 링크를 열어 주세요.',
        'business_closing'    => '궁금한 점이 있으면 {business_name}에 문의해 주세요.',
        'sent_by'             => '{business_name}을(를) 대신하여 OtterNova에서 보냄',
    ],
    'login_otp' => [
        'subject' => 'OtterNova 로그인 코드',
        'body'    => "{full_name}님, 안녕하세요.\n\n로그인 코드는 {otp}입니다. 이 코드는 {minutes}분 후에 만료됩니다.\n\n로그인을 시도하지 않았다면 비밀번호를 변경해 주세요.",
        'html'    => "{full_name}님, 안녕하세요.\n\n로그인 코드:\n\n[[code]]{otp}[[/code]]\n\n이 코드는 {minutes}분 후에 만료됩니다.\n\n로그인을 시도하지 않았다면 비밀번호를 변경해 주세요.",
    ],
    'account_activation' => [
        'subject' => 'OtterNova 계정을 활성화하세요',
        'body'    => "{full_name}님, 안녕하세요.\n\nOtterNova에 가입해 주셔서 감사합니다. 아래 링크를 열어 계정을 활성화해 주세요.\n\n{link}\n\n이 링크는 {hours}시간 후에 만료됩니다. 가입하지 않았다면 이 이메일을 무시하셔도 됩니다.",
        'button'  => '계정 활성화',
    ],
    'account_exists'     => [
        'subject' => 'OtterNova 계정 안내',
        'body'    => "{full_name}님, 안녕하세요.\n\n누군가 이 이메일 주소로 OtterNova에 가입하려고 했지만, 이 주소로 된 계정이 이미 있습니다. 여기에서 로그인할 수 있습니다.\n\n{link}\n\n비밀번호를 잊으셨다면 로그인 페이지에서 \"비밀번호 찾기\"를 이용해 주세요. 본인이 아니라면 이 이메일을 무시하셔도 됩니다.",
        'button'  => '로그인',
    ],
    'business_invitation' => [
        'subject' => '{inviter}님이 OtterNova의 {business_name}에 초대했습니다',
        'body'    => "안녕하세요.\n\n{inviter}님이 OtterNova의 {business_name}에서 {role}(으)로 함께 일하도록 초대했습니다. 아래 링크를 열어 이 이메일 주소로 계정을 만들어 주세요.\n\n{link}\n\n이 링크는 {days}일 후에 만료됩니다. 예상하지 못한 초대라면 이 이메일을 무시하셔도 됩니다.",
        'button'  => '계정 만들기',
    ],
    'business_invitation_existing' => [
        'subject' => '{inviter}님이 OtterNova의 {business_name}에 당신을 초대했습니다',
        'body'    => "{full_name}님, 안녕하세요.\n\n{inviter}님이 OtterNova의 {business_name}에서 {role}(으)로 일하도록 당신을 초대했습니다. 수락해야만 참여하게 됩니다. 이 링크를 열고 \"수락\"을 선택해 주세요.\n\n{link}\n\n수락하기 전까지 {business_name}은(는) 당신의 계정을 볼 수 없습니다. 링크는 {days}일 후 만료됩니다. 참여를 원하지 않으시면 이 이메일을 무시하셔도 됩니다.",
        'button'  => '초대 확인',
    ],
    'password_reset'     => [
        'subject' => 'OtterNova 비밀번호 재설정',
        'body'    => "{full_name}님, 안녕하세요.\n\nOtterNova 계정의 비밀번호 재설정 요청을 받았습니다. 아래 링크를 열어 새 비밀번호를 정해 주세요.\n\n{link}\n\n이 링크는 {minutes}분 후에 만료되며 한 번만 사용할 수 있습니다. 요청하지 않았다면 이 이메일을 무시하셔도 됩니다. 비밀번호는 그대로 유지됩니다.",
        'button'  => '비밀번호 재설정',
    ],
    'order_cancelled'    => [
        'subject' => '{business_name}의 주문 {order_number}이(가) 취소되었습니다',
        'body'    => "{first_name}님, 안녕하세요.\n\n{business_name}의 주문 {order_number}이(가) 취소되었습니다. 결제된 금액이 없으므로 환불할 금액도 없습니다.\n\n주문 내역은 여기에서 확인할 수 있습니다.\n\n{link}\n\n궁금한 점이 있으면 {business_name}에 문의해 주세요.",
        'button'  => '주문 확인',
    ],
    'order_cancelled_paid' => [
        'subject' => '{business_name}의 주문 {order_number}이(가) 취소되었습니다',
        'body'    => "{first_name}님, 안녕하세요.\n\n{business_name}의 주문 {order_number}이(가) 취소되었습니다. 이 주문에 {amount}을(를) 결제하셨으며, {business_name}에서 환불해 드릴 것입니다. 환불 방법에 대해 연락을 드릴 수 있습니다.\n\n주문 내역은 여기에서 확인할 수 있습니다.\n\n{link}\n\n궁금한 점이 있으면 {business_name}에 문의해 주세요.",
        'button'  => '주문 확인',
    ],
    'order_rescheduled'  => [
        'subject' => '{business_name} 예약이 {to}(으)로 변경되었습니다',
        'body'    => "{first_name}님, 안녕하세요.\n\n{business_name}의 {service} 예약(주문 {order_number})이 {from}에서 {to}(으)로 변경되었습니다.\n\n주문 내역은 여기에서 확인할 수 있습니다.\n\n{link}\n\n이 시간이 맞지 않으면 {business_name}에 문의해 주세요.",
        'button'  => '주문 확인',
    ],
    'order_placed'       => [
        'subject'        => '{business_name} 주문 {order_number}',
        'body'           => "{first_name}님, 안녕하세요.\n\n{business_name}에 주문해 주셔서 감사합니다. 주문 번호는 {order_number}입니다.\n\n{items}\n\n합계: {total}\n\n아직 결제되지 않았습니다. 결제 수단: {method}\n{how}\n\n여기에서 주문을 확인하고 결제한 후, 결제 완료를 알려 주세요.\n\n{link}\n\n결제가 완료될 때까지 주문이 취소될 수 있습니다.",
        'html'           => "{first_name}님, 안녕하세요.\n\n{business_name}에 주문해 주셔서 감사합니다. 주문 번호는 {order_number}입니다.\n\n{items}\n\n[[panel]]아직 결제되지 않았습니다. 결제 수단: {method}\n{how}[[/panel]]\n\n여기에서 주문을 확인하고 결제한 후, 결제 완료를 알려 주세요.\n\n{link}\n\n결제가 완료될 때까지 주문이 취소될 수 있습니다.",
        'button'         => '주문 확인 및 결제',
        'total-label'    => '합계',
        'promptpay'      => '주문 페이지의 PromptPay QR 코드를 스캔하세요. 금액이 이미 입력되어 있습니다.',
        'shipping'       => '배송: {0}',
        'shipping-label' => '배송',
        'no-instruction' => '{business_name}에서 결제 방법을 안내해 드릴 것입니다.',
    ],
    'order_placed_paid'  => [
        'subject' => '{business_name} 주문 {order_number}',
        'body'    => "{first_name}님, 안녕하세요.\n\n{business_name}에 주문해 주셔서 감사합니다. 주문 번호는 {order_number}입니다.\n\n{items}\n\n합계: {total}, {method}(으)로 결제 완료.\n\n주문 내역은 여기에서 확인할 수 있습니다.\n\n{link}",
        'html'    => "{first_name}님, 안녕하세요.\n\n{business_name}에 주문해 주셔서 감사합니다. 주문 번호는 {order_number}입니다.\n\n{items}\n\n{method}(으)로 결제 완료.\n\n주문 내역은 여기에서 확인할 수 있습니다.\n\n{link}",
        'button'  => '주문 확인',
    ],
    'order_history_link' => [
        'subject' => '{business_name} 주문 내역',
        'body'    => "안녕하세요.\n\n누군가 이 이메일 주소({email})로 {business_name}에서 한 주문을 보여 달라고 요청했습니다. 아래 링크를 열어 확인하세요.\n\n{link}\n\n이 링크는 {minutes}분 동안 한 번만 사용할 수 있습니다. 요청하지 않았다면 이 이메일을 무시하셔도 됩니다. 아무에게도 정보가 표시되지 않았습니다.",
        'button'  => '주문 내역 보기',
    ],
];
