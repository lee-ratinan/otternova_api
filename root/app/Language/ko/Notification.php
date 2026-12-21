<?php
// The notifications' titles and messages, by event_type (see App\Libraries\Notifier::EVENTS); {placeholders} come
// from notification_master.message_params. Then the endpoints' own messages.
return [
    'payment' => [
        'slip_submitted' => [
            'title'   => '확인할 결제',
            'message' => '{business}에서 청구서 {invoice_no}에 대해 {amount}을(를) 결제했습니다. 영수증을 확인하고 승인해 주세요.',
        ],
        'approved' => [
            'title'   => '결제 승인됨',
            'message' => '청구서 {invoice_no}에 대한 {amount} 결제가 승인되었습니다. 감사합니다.',
        ],
        'rejected' => [
            'title'   => '결제 거절됨',
            'message' => '청구서 {invoice_no}에 대한 결제가 거절되었습니다: {reason}. 다시 결제해 주세요.',
        ],
    ],

    'order' => [
        'cancelled' => [
            'title'   => '취소된 주문의 환불 필요',
            'message' => '주문 {order_number}이(가) {by}에 의해 취소되었습니다: {reason}. {amount}이(가) 결제되었습니다. 환불해 주세요.',
        ],
        'booked' => [
            'title'   => '새 예약: {service}',
            'message' => '{customer}님이 {when}에 {store}에서 {service}을(를) 예약했습니다(주문 {order_number}). 결제: {payment}.',
        ],
        'seats_booked' => [
            'title'   => '{seats}석 추가 예약: {session}',
            'message' => '{customer}님이 {when}에 {store}에서 열리는 {session}을(를) {seats}석 예약했습니다. 현재 {capacity}석 중 {booked}석이 예약되었습니다(주문 {order_number}). 결제: {payment}.',
        ],
        'payment_reported' => [
            'title'   => '확인할 결제: {order_number}',
            'message' => '{customer}님이 주문 {order_number}에 대해 {method}(으)로 {amount}을(를) 결제했다고 알려 왔습니다{reference}. 확인한 후 수령 완료로 표시해 주세요.',
        ],
        'cancelled_unpaid' => [
            'title'   => '주문 취소됨',
            'message' => '주문 {order_number}이(가) {by}에 의해 취소되었습니다: {reason}. 결제되지 않은 주문입니다.',
        ],
        'placed' => [
            'title'   => '새 주문: {order_number}',
            'message' => '{customer}님이 {amount}의 주문 {order_number}을(를) 했습니다. 상품을 준비해 주세요. 결제: {payment}.',
        ],
        'rescheduled' => [
            'title'   => '예약 변경됨: {service}',
            'message' => '{customer}님의 {store} {service} 예약(주문 {order_number})이 {from}에서 {to}(으)로 변경되었습니다.',
        ],
        'booking_cancelled' => [
            'title'   => '예약 취소됨: {service}',
            'message' => '{customer}님의 {when} {store} {service} 예약(주문 {order_number})이 취소되었습니다: {reason}.',
        ],
        'payment_failed' => [
            'title'   => '결제 실패: {order_number}',
            'message' => '주문 {order_number}에 대한 {method} {amount} 결제가 처리되지 않았습니다: {reason}. 고객에게 연락해 주세요.',
        ],
    ],

    'invoice' => [
        'issued' => [
            'title'   => '새 청구서: {invoice_no}',
            'message' => '{business}의 {amount} 청구서 {invoice_no}이(가) 발행되었습니다. {due}까지 결제해 주세요.',
        ],
    ],

    'subscription' => [
        'suspended' => [
            'title'   => '구독 정지됨',
            'message' => '{business}의 구독이 정지되었습니다. 다시 활성화하려면 미결제 청구서를 결제하거나 저희에게 문의해 주세요.',
        ],
        'expiring' => [
            'title'   => '구독 만료 예정',
            'message' => '{business}의 정지된 구독이 {expires}에 만료되며, 미결제 청구서는 무효 처리됩니다. 구독을 유지하려면 결제해 주세요.',
        ],
        'cancelled' => [
            'title'   => '구독 취소됨',
            'message' => '{business}의 구독이 취소되었습니다.',
        ],
    ],

    'withholding' => [
        'requested' => [
            'title'   => '검토할 원천징수',
            'message' => '{business}에서 {rule}에 따른 원천징수를 요청했습니다. 요청을 검토해 주세요.',
        ],
        'approved' => [
            'title'   => '원천징수 승인됨',
            'message' => '이제 {business}은(는) {rule}에 따라 원천징수할 수 있습니다. 앞으로 청구서에 반영됩니다.',
        ],
        'rejected' => [
            'title'   => '원천징수 거절됨',
            'message' => '{business}의 원천징수 요청이 거절되었습니다. 궁금한 점이 있으면 저희에게 문의해 주세요.',
        ],
    ],

    'certificate' => [
        'submitted' => [
            'title'   => '확인할 증명서: {invoice_no}',
            'message' => '{business}에서 청구서 {invoice_no}에 대한 {amount}의 원천징수 증명서를 보냈습니다. 확인해 주세요.',
        ],
        'accepted' => [
            'title'   => '증명서 승인됨',
            'message' => '청구서 {invoice_no}에 대한 원천징수 증명서가 승인되었습니다. 감사합니다.',
        ],
        'rejected' => [
            'title'   => '증명서 거절됨',
            'message' => '청구서 {invoice_no}에 대한 원천징수 증명서가 거절되었습니다: {reason}. 다시 보내 주세요.',
        ],
    ],

    'invitation' => [
        'accepted' => [
            'title'   => '{name}님이 합류했습니다',
            'message' => '{name}님이 초대를 수락하고 {role}(으)로 합류했습니다.',
        ],
    ],

    'review' => [
        'submitted' => [
            'title'   => '새 리뷰: {artifact}',
            'message' => '{customer}님이 {artifact}에 별점 {rating}점을 주었습니다. 리뷰를 승인하거나 숨겨 주세요.',
        ],
    ],

    // order.payment_failed with no reason recorded
    'no_reason' => '사유 없음',

    // the reason of an order cancelled by orders:expire-unpaid
    'unpaid_expired' => '기한 내에 결제되지 않음',

    // a person's role in a business, for invitation.accepted
    'client_role' => [
        'O' => '소유자',
        'M' => '매니저',
        'E' => '직원',
    ],

    // a booking's payment, for the people serving it
    'payment_state' => [
        'paid'     => '결제 완료',
        'at_store' => '매장에서 결제 예정',
        'awaiting' => '아직 미결제이므로 취소되거나 방문하지 않을 수 있음',
    ],

    'moderation' => [
        'flagged' => [
            'title'   => 'Otternova가 {subject}에 대해 수정을 요청했습니다',
            'message' => '사유: {reason}. {message} 수정한 후 저장해 주세요. Otternova에서 다시 검토합니다.',
        ],
        'blocked' => [
            'title'   => '{subject}이(가) 차단되었습니다',
            'message' => 'Otternova가 OtterNovaMart에서 {subject}을(를) 내렸습니다. 사유: {reason}. {message} 수정한 후 저장해 주세요. Otternova가 차단을 해제하면 다시 판매할 수 있습니다.',
        ],
        'unblocked' => [
            'title'   => '{subject}의 차단이 해제되었습니다',
            'message' => 'Otternova가 {subject}의 차단을 해제했으며, 차단 전 상태로 돌아갔습니다. {message}',
        ],
        'removed' => [
            'title'   => '{subject}이(가) 삭제되었습니다',
            'message' => 'Otternova가 {subject}을(를) 영구적으로 삭제했습니다. 사유: {reason}. {message} 기존 주문은 그대로 유효합니다.',
        ],
    ],

    // why Otternova flagged, blocked or removed something (ModerationEventModel::REASONS), for moderation.*
    'moderation_reason' => [
        'PROHIBITED'            => '금지 또는 제한 품목',
        'MISLEADING'            => '오해의 소지가 있거나 부정확한 정보',
        'INTELLECTUAL_PROPERTY' => '지식재산권 문제',
        'AUDIENCE'              => '대상 고객층에 적합하지 않음',
        'BUSINESS_TYPE'         => '비즈니스 유형과 맞지 않음',
        'PRICING'               => '가격 문제',
        'OTHER'                 => '기타',
    ],

    'report' => [
        'submitted' => [
            'title'   => '신고: {subject}',
            'message' => '방문자가 {business}의 {subject}을(를) 신고했습니다: {reason}. 검토해 주세요.',
        ],
    ],

    // what a mart visitor reported (ModerationReportModel::REASONS), for report.submitted
    'report_reason' => [
        'PROHIBITED'            => '금지되거나 불법적인 상품 또는 서비스',
        'SCAM'                  => '사기',
        'MISLEADING'            => '오해의 소지가 있는 정보',
        'INTELLECTUAL_PROPERTY' => '저작권 또는 상표권 침해',
        'OFFENSIVE'             => '불쾌하거나 혐오스러운 콘텐츠',
        'CHILD_SAFETY'          => '아동 안전',
        'OTHER'                 => '기타',
    ],

    // support tickets (App\Libraries\SupportNotices)
    'support' => [
        'opened' => [
            'title'   => '새 지원 티켓 {reference}',
            'message' => '{business}에서 "{subject}" 티켓을 열었습니다. 확인해 주세요.',
        ],
        'client_replied' => [
            'title'   => '{reference}에 답변',
            'message' => '{business}에서 "{subject}"에 답변했습니다.',
        ],
        'assigned' => [
            'title'   => '나에게 배정됨: {reference}',
            'message' => '{business}의 "{subject}"을(를) 이제 내가 처리합니다.',
        ],
        'transferred' => [
            'title'   => '지원 티켓이 내 팀으로 이동됨: {reference}',
            'message' => '{business}의 "{subject}"이(가) 내 부서로 이동되었습니다.',
        ],
        'replied' => [
            'title'   => 'Otternova 답변: {reference}',
            'message' => 'Otternova 고객 지원팀이 "{subject}"에 답변했습니다.',
        ],
        'resolved' => [
            'title'   => '지원 티켓 해결됨: {reference}',
            'message' => 'Otternova 고객 지원팀이 "{subject}"을(를) 해결됨으로 표시했습니다. 아직 도움이 필요하면 답변해 주세요.',
        ],
    ],

    'invalidRequest' => '요청을 읽을 수 없습니다. 페이지를 새로고침한 후 다시 시도해 주세요.',
    'invalidStatus'  => '읽지 않음 또는 읽음을 선택해 주세요.',
    'notFound'       => '이 알림을 찾을 수 없습니다.',
    'loadFailed'     => '알림을 불러오지 못했습니다. 다시 시도해 주세요.',
    'saveFailed'     => '알림을 업데이트하지 못했습니다. 다시 시도해 주세요.',
    'allRead'        => '모든 알림을 읽음으로 표시했습니다.',
    'deleted'        => '알림이 삭제되었습니다.',
    'readDeleted'    => '읽은 알림을 삭제했습니다: {0}.',
];
