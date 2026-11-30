<?php
/**
 * แม่แบบ config/env.local.php สำหรับ server จริง (bit-online.net/maintenance)
 * คัดไฟล์นี้ทั้งไฟล์เป็น env.local.php ได้เลย แล้วแก้เฉพาะ user / password
 *
 * มีแค่บัญชี "อ่านอย่างเดียว" ของฐานอื่น (แหล่งหลักฐานวันที่ซื้อ + ทะเบียนประกันจาก setupsystem)
 * ไม่มีบล็อก database / customer_mysql / inventory_mysql — บัญชีจริงของระบบซ่อมอยู่ใน config/database.php ฯลฯ บน server แล้ว
 * ห้ามใส่ session_name (บน server ต้องใช้ session ร่วมกับ bitlogin)
 *
 * บล็อกที่ยังเป็น CHANGE_ME ระบบจะข้ามให้ (เหมือนไม่ได้ใส่) — กรอกทีละบล็อกได้
 * ตรวจผล: หน้าตั้งค่าระบบ → แหล่งหลักฐานวันที่ซื้อ (ติ๊กเขียว = ใช้ได้)
 */

return array(
    // ส่งเครื่องจากคลัง (ตาราง stock_old)
    'stockparts_mysql' => array(
        'host' => 'localhost',
        'user' => 'CHANGE_ME',
        'password' => 'CHANGE_ME',
        'name' => 'biton_stockparts',
    ),
    // ประวัติติดตั้ง (ตาราง installation_history)
    'production_mysql' => array(
        'host' => 'localhost',
        'user' => 'CHANGE_ME',
        'password' => 'CHANGE_ME',
        'name' => 'biton_production',
    ),
    // ส่งมอบ / ใบสั่งติดตั้ง / ประกันซื้อเพิ่ม (historical_serials, po_order_part_serials, setup_orders, warranty_extended)
    'setup_mysql' => array(
        'host' => 'localhost',
        'user' => 'CHANGE_ME',
        'password' => 'CHANGE_ME',
        'name' => 'biton_setup',
    ),
);
