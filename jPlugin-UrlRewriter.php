<?php
/**
 * Plugin Name: jPlugin-UrlRewriter
 * Plugin URI: https://dev.jirath.com/
 * Description: ปลั๊กอินสำหรับเปลี่ยน URL แบบ Absolute ให้เป็นแบบ Relative (หรือเปลี่ยนเป็น URL อื่น) ทำงานด้วย Output Buffer พร้อมหน้าตั้งค่าในระบบหลังบ้าน
 * Version: 1.0.1
 * Author: JIRATH BURAPARATH
 * Author URI: https://www.jirath.com
 * Text Domain: jurlrewriter
 * License: GPL v2 or later
 */

// ป้องกันการเข้าถึงไฟล์โดยตรง
if (!defined('ABSPATH')) {
    exit;
}

/**
 * 1. สร้างเมนูตั้งค่าในระบบหลังบ้าน (Settings > URL Rewriter)
 */
function jurlrewriter_admin_menu() {
    add_options_page(
        'URL Rewriter Settings',
        'URL Rewriter',
        'manage_options',
        'jurlrewriter-settings',
        'jurlrewriter_settings_page'
    );
}
add_action('admin_menu', 'jurlrewriter_admin_menu');

/**
 * 2. ลงทะเบียนตัวแปรสำหรับบันทึกการตั้งค่าลงเครื่อง
 */
function jurlrewriter_register_settings() {
    register_setting(
        'jurlrewriter_options_group', 
        'jurlrewriter_urls',
        array(
            'sanitize_callback' => 'sanitize_textarea_field',
            'default'           => "https://dev.example.com\nhttp://dev.example.com"
        )
    );
}
add_action('admin_init', 'jurlrewriter_register_settings');

/**
 * 3. แจกแจงหน้าจอ UI สำหรับตั้งค่า
 */
function jurlrewriter_settings_page() {
    // ป้องกันความปลอดภัยอีกชั้นสำหรับสิทธิ์การเข้าถึงเมนูนี้
    if (!current_user_can('manage_options')) {
        wp_die(__('You do not have sufficient permissions to access this page.'));
    }

    // กำหนดค่าเริ่มต้นเพื่อให้ user เห็นตัวอย่างการใช้งาน
    $default_val = "https://dev.example.com\nhttp://dev.example.com";
    ?>
    <div class="wrap">
        <h2>URL Rewriter Settings</h2>
        <p>ตั้งค่า URL ที่ต้องการลบ หรือแทนที่บนหน้าเว็บไซต์ (ไม่กระทบการทำงานและหน้า Admin ระบบหลังบ้าน)</p>
        <form method="post" action="options.php">
            <?php settings_fields('jurlrewriter_options_group'); ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">
                        รายการ URL<br>
                        <small style="font-weight:normal;">(ใส่บรรทัดละ 1 URL)</small>
                    </th>
                    <td>
                        <textarea name="jurlrewriter_urls" rows="10" cols="60" class="large-text code" style="padding:10px;"><?php echo esc_textarea(get_option('jurlrewriter_urls', $default_val)); ?></textarea>
                        <p class="description" style="line-height:1.6;">
                            <strong>วิธีใช้งาน:</strong><br>
                            1. <strong>ทำเป็น Relative URL (ตัด Domain สั้นลง):</strong> ใส่แค่ URL เฉยๆ เช่น <code>https://dev.example.com</code><br>&nbsp;&nbsp;&nbsp;&nbsp;ผลลัพธ์: <i>URL ดังกล่าวจะถูกลบออก เหลือแค่ /path ตัวอย่างเช่น /xxx/xx/11</i><br>
                            2. <strong>เปลี่ยนเป็นโดเมนใหม่ (แทนที่คำ):</strong> ให้ใช้เครื่องหมายไปป์ (<code>|</code>) คั่น เช่น <code>https://dev.site.com|https://prod.site.com</code>
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

/**
 * 4. ฟังก์ชันดึงค่าและแปลงเป็น Array สำหรับการหาและแทนที่
 */
function jurlrewriter_get_replacements() {
    $option_urls = get_option('jurlrewriter_urls', "https://dev.example.com");
    $lines = explode("\n", str_replace("\r", "", $option_urls));
    
    $replacements = array();
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) continue;
        
        // ตรวจสอบว่ามีการแบ่งคำด้วย | หรือไม่
        $parts = explode('|', $line, 2);
        $search = trim($parts[0]);
        $replace = isset($parts[1]) ? trim($parts[1]) : '';
        
        // 1. เพิ่มกฎการแทนที่แบบ URL ปกติ
        $replacements[$search] = $replace;
        
        // 2. เพิ่มกฎการแทนที่แบบ Escape JSON เผื่อโดนแปลงเครื่องหมาย / ไปเป็น \/
        $search_escaped = str_replace('/', '\/', $search);
        if ($search_escaped !== $search) {
            $replace_escaped = str_replace('/', '\/', $replace);
            $replacements[$search_escaped] = $replace_escaped;
        }
    }
    
    return $replacements;
}

/**
 * 5. ฟังก์ชันแทนที่ HTML สำหรับหน้า Website (Callback)
 */
function jurlrewriter_ob_callback($buffer) {
    // ป้องกันกรณีที่ไม่มีข้อมูล Buffer
    if (empty($buffer) || !is_string($buffer)) {
        return $buffer;
    }

    $replacements = jurlrewriter_get_replacements();
    if (empty($replacements)) {
        return $buffer;
    }

    $search = array_keys($replacements);
    $replace = array_values($replacements);

    // ทำการแทนที่ข้อมูล
    return str_replace($search, $replace, $buffer);
}

/**
 * 6. ตรวจจับ Output ฝั่ง Frontend 
 */
function jurlrewriter_start_ob() {
    // ไม่ยุ่งเกี่ยวกับหลังบ้าน (wp-admin), REST API, และ AJAX
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('DOING_AJAX') && DOING_AJAX)) {
        return;
    }
    
    ob_start('jurlrewriter_ob_callback');
}

// ผูก Hook ก่อนการ Render หน้าเว็บ
add_action('template_redirect', 'jurlrewriter_start_ob', 1);
