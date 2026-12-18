<?php
/**
 * Ma trận phân quyền. Quyền được kiểm tra ở server trên từng route
 * (App\Middleware\PermissionMiddleware) - menu chỉ ẩn/hiện cho tiện, không thay thế kiểm tra.
 */
return [
    'roles' => [
        'customer' => 'Khách hàng',
        'catalog_staff' => 'Nhân viên danh mục',
        'order_staff' => 'Nhân viên đơn hàng',
        'admin' => 'Quản trị viên',
    ],
    'permissions' => [
        'admin.access' => 'Vào khu quản trị',
        'catalog.manage' => 'Sản phẩm, SKU, ảnh, mô hình 3D, danh mục, thương hiệu',
        'content.manage' => 'Banner, bài viết, mã giảm giá',
        'orders.manage' => 'Xử lý đơn hàng',
        'payments.view' => 'Xem các lần thanh toán',
        'payments.reconcile' => 'Đối soát thanh toán',
        'contacts.manage' => 'Liên hệ khách hàng',
        'reports.view' => 'Thống kê doanh thu',
        'users.manage' => 'Tài khoản & vai trò',
        'logs.view' => 'Nhật ký thao tác',
    ],
    'grants' => [
        'customer' => [],
        'catalog_staff' => ['admin.access', 'catalog.manage', 'content.manage'],
        'order_staff' => ['admin.access', 'orders.manage', 'payments.view', 'payments.reconcile', 'contacts.manage'],
        'admin' => ['*'],
    ],
];
