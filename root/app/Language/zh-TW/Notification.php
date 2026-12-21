<?php
// The notifications' titles and messages, by event_type (see App\Libraries\Notifier::EVENTS); {placeholders} come
// from notification_master.message_params. Then the endpoints' own messages.
return [
    'payment' => [
        'slip_submitted' => [
            'title'   => '待核對的付款',
            'message' => '{business} 已為帳單 {invoice_no} 支付 {amount}。請核對憑證並核准。',
        ],
        'approved' => [
            'title'   => '付款已核准',
            'message' => '您為帳單 {invoice_no} 支付的 {amount} 已核准。謝謝。',
        ],
        'rejected' => [
            'title'   => '付款遭拒',
            'message' => '您為帳單 {invoice_no} 的付款遭拒：{reason}。請重新付款。',
        ],
    ],

    'order' => [
        'cancelled' => [
            'title'   => '已取消訂單需要退款',
            'message' => '訂單 {order_number} 已由 {by} 取消：{reason}。已付款 {amount}。請辦理退款。',
        ],
        'booked' => [
            'title'   => '新預約：{service}',
            'message' => '{customer} 預約了您在 {when} 於 {store} 的 {service}（訂單 {order_number}）。付款：{payment}。',
        ],
        'seats_booked' => [
            'title'   => '又有 {seats} 個名額被預訂：{session}',
            'message' => '{customer} 預訂了 {when} 於 {store} 的 {session} 共 {seats} 個名額；目前已預訂 {booked}/{capacity}（訂單 {order_number}）。付款：{payment}。',
        ],
        'payment_reported' => [
            'title'   => '待核對的付款：{order_number}',
            'message' => '{customer} 表示已透過 {method}{reference} 為訂單 {order_number} 支付 {amount}。請核對並標記為已收款。',
        ],
        'cancelled_unpaid' => [
            'title'   => '訂單已取消',
            'message' => '訂單 {order_number} 已由 {by} 取消：{reason}。此訂單尚未付款。',
        ],
        'placed' => [
            'title'   => '新訂單：{order_number}',
            'message' => '{customer} 下了訂單 {order_number}，金額 {amount}。請準備商品。付款：{payment}。',
        ],
        'rescheduled' => [
            'title'   => '預約已改期：{service}',
            'message' => '{customer} 在 {store} 的 {service}（訂單 {order_number}）已從 {from} 改到 {to}。',
        ],
        'booking_cancelled' => [
            'title'   => '預約已取消：{service}',
            'message' => '{customer} 於 {when} 在 {store} 的 {service}（訂單 {order_number}）已取消：{reason}。',
        ],
        'payment_failed' => [
            'title'   => '付款失敗：{order_number}',
            'message' => '訂單 {order_number} 透過 {method} 支付的 {amount} 未成功：{reason}。請與顧客聯繫。',
        ],
    ],

    'invoice' => [
        'issued' => [
            'title'   => '新帳單：{invoice_no}',
            'message' => '{business} 的帳單 {invoice_no}（{amount}）已開立。請在 {due} 前付款。',
        ],
    ],

    'subscription' => [
        'suspended' => [
            'title'   => '訂閱已暫停',
            'message' => '{business} 的訂閱已暫停。請支付到期的帳單或聯絡我們以重新啟用。',
        ],
        'expiring' => [
            'title'   => '訂閱即將到期',
            'message' => '{business} 已暫停的訂閱將於 {expires} 到期，未付的帳單將作廢。請付款以繼續使用。',
        ],
        'cancelled' => [
            'title'   => '訂閱已取消',
            'message' => '{business} 的訂閱已取消。',
        ],
    ],

    'withholding' => [
        'requested' => [
            'title'   => '待審核的扣繳申請',
            'message' => '{business} 申請依 {rule} 扣繳稅款。請審核該申請。',
        ],
        'approved' => [
            'title'   => '扣繳已核准',
            'message' => '{business} 現在可以依 {rule} 扣繳稅款，今後的帳單將計算扣繳。',
        ],
        'rejected' => [
            'title'   => '扣繳未獲核准',
            'message' => '{business} 的扣繳申請未獲核准。如有疑問請聯絡我們。',
        ],
    ],

    'certificate' => [
        'submitted' => [
            'title'   => '待核對的憑單：{invoice_no}',
            'message' => '{business} 已提交帳單 {invoice_no} 的扣繳憑單（{amount}）。請核對。',
        ],
        'accepted' => [
            'title'   => '憑單已接受',
            'message' => '帳單 {invoice_no} 的扣繳憑單已被接受。謝謝。',
        ],
        'rejected' => [
            'title'   => '憑單被退回',
            'message' => '帳單 {invoice_no} 的扣繳憑單被退回：{reason}。請重新提交。',
        ],
    ],

    'invitation' => [
        'accepted' => [
            'title'   => '{name} 已加入',
            'message' => '{name} 已接受您的邀請，以{role}身分加入。',
        ],
    ],

    'review' => [
        'submitted' => [
            'title'   => '新評價：{artifact}',
            'message' => '{customer} 給 {artifact} {rating} 顆星。請核准或隱藏該評價。',
        ],
    ],

    // order.payment_failed with no reason recorded
    'no_reason' => '未說明原因',

    // the reason of an order cancelled by orders:expire-unpaid
    'unpaid_expired' => '未在期限內付款',

    // a person's role in a business, for invitation.accepted
    'client_role' => [
        'O' => '負責人',
        'M' => '經理',
        'E' => '員工',
    ],

    // a booking's payment, for the people serving it
    'payment_state' => [
        'paid'     => '已付款',
        'at_store' => '到店付款',
        'awaiting' => '尚未付款，因此仍可能被取消或未到場',
    ],

    'moderation' => [
        'flagged' => [
            'title'   => 'Otternova 已標記 {subject}',
            'message' => '原因：{reason}。{message} 請修改並儲存，Otternova 將再次審核。',
        ],
        'blocked' => [
            'title'   => '{subject} 已被封鎖',
            'message' => 'Otternova 已將 {subject} 從 OtterNovaMart 下架。原因：{reason}。{message} 請修改並儲存；Otternova 解除封鎖後即可重新上架。',
        ],
        'unblocked' => [
            'title'   => '{subject} 已解除封鎖',
            'message' => 'Otternova 已解除 {subject} 的封鎖，已恢復到封鎖前的狀態。{message}',
        ],
        'removed' => [
            'title'   => '{subject} 已被移除',
            'message' => 'Otternova 已永久移除 {subject}。原因：{reason}。{message} 現有訂單仍會照常處理。',
        ],
    ],

    // why Otternova flagged, blocked or removed something (ModerationEventModel::REASONS), for moderation.*
    'moderation_reason' => [
        'PROHIBITED'            => '禁止或受限的物品',
        'MISLEADING'            => '誤導或不正確的資訊',
        'INTELLECTUAL_PROPERTY' => '智慧財產權問題',
        'AUDIENCE'              => '不適合其受眾',
        'BUSINESS_TYPE'         => '與業務類型不符',
        'PRICING'               => '價格問題',
        'OTHER'                 => '其他',
    ],

    'report' => [
        'submitted' => [
            'title'   => '檢舉：{subject}',
            'message' => '一位訪客檢舉了 {business} 的 {subject}：{reason}。請審核。',
        ],
    ],

    // what a mart visitor reported (ModerationReportModel::REASONS), for report.submitted
    'report_reason' => [
        'PROHIBITED'            => '禁止或非法的商品或服務',
        'SCAM'                  => '詐騙',
        'MISLEADING'            => '誤導性資訊',
        'INTELLECTUAL_PROPERTY' => '侵犯著作權或商標',
        'OFFENSIVE'             => '冒犯或仇恨內容',
        'CHILD_SAFETY'          => '兒童安全',
        'OTHER'                 => '其他',
    ],

    // support tickets (App\Libraries\SupportNotices)
    'support' => [
        'opened' => [
            'title'   => '新的支援工單 {reference}',
            'message' => '{business} 建立了「{subject}」，請查看。',
        ],
        'client_replied' => [
            'title'   => '{reference} 有新回覆',
            'message' => '{business} 回覆了「{subject}」。',
        ],
        'assigned' => [
            'title'   => '已指派給您：{reference}',
            'message' => '{business} 的「{subject}」現由您處理。',
        ],
        'transferred' => [
            'title'   => '工單已移轉到您的團隊：{reference}',
            'message' => '{business} 的「{subject}」已移轉到您的部門。',
        ],
        'replied' => [
            'title'   => 'Otternova 已回覆：{reference}',
            'message' => 'Otternova 支援團隊回覆了「{subject}」。',
        ],
        'resolved' => [
            'title'   => '支援工單已解決：{reference}',
            'message' => 'Otternova 支援團隊已將「{subject}」標示為已解決。如仍需協助，請回覆。',
        ],
    ],

    'invalidRequest' => '無法讀取請求。請重新載入頁面後再試。',
    'invalidStatus'  => '請選擇未讀或已讀。',
    'notFound'       => '找不到此通知。',
    'loadFailed'     => '無法載入通知。請再試一次。',
    'saveFailed'     => '無法更新通知。請再試一次。',
    'allRead'        => '所有通知已標示為已讀。',
    'deleted'        => '通知已刪除。',
    'readDeleted'    => '已刪除已讀通知：{0}。',
];
