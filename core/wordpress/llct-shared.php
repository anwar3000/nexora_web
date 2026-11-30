<?php
/**
 * Plugin Name: LLCT Shared Data
 * Description: Connects this WordPress site (llct.net) to the shared LLCT data and contact inbox used by nexoracctv.com, llct.ae and o2iot.ae.
 * Version: 1.0
 * Author: Leaders Line Trading LLC
 *
 * Install: deploy.sh copies this file to /var/www/html/net/wp-content/mu-plugins/llct-shared.php (must-use plugin, always on).
 *
 * Shortcodes (use in any page, post or widget):
 *   [llct field="contact.mobile"]            → +971 50 803 1282      (any dotted path in company.json)
 *   [llct field="contact.whatsapp" link="wa"] → WhatsApp link
 *   [llct field="contact.email" link="mail"]  → mailto link
 *   [llct field="contact.landline" link="tel"]
 *   [llct_people]                            → Sales & Technical Director cards
 *   [llct_products site="" category=""]      → product cards (site = nexora|ae|o2iot, category = CCTV|IoT|Software|Automation)
 *   [llct_contact_form interest="General"]   → contact form → shared inbox (/api/admin/) + e-mail
 *   [llct_approvals]                         → SIRA / ADMCC approvals list
 */
if (!defined('ABSPATH')) exit;

function llct_data(): array {
    static $d = null;
    if ($d !== null) return $d;
    $file = defined('LLCT_DATA_FILE') ? LLCT_DATA_FILE : '/var/www/html/shared/data/company.json';
    $d = is_readable($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    return $d;
}

function llct_get(string $path) {
    $v = llct_data();
    foreach (explode('.', $path) as $k) { if (is_array($v) && array_key_exists($k, $v)) $v = $v[$k]; else return ''; }
    return $v;
}

function llct_tel(string $n): string { $d = preg_replace('/[^+\d]/', '', $n); if (str_starts_with($d, '0')) $d = '+971' . substr($d, 1); return 'tel:' . $d; }

add_shortcode('llct', function ($a) {
    $a = shortcode_atts(['field' => '', 'link' => ''], $a);
    $v = llct_get($a['field']);
    if (is_array($v)) $v = implode(', ', array_filter($v, 'is_scalar'));
    $v = (string)$v;
    switch ($a['link']) {
        case 'tel':  return '<a href="' . esc_attr(llct_tel($v)) . '">' . esc_html($v) . '</a>';
        case 'mail': return '<a href="mailto:' . esc_attr($v) . '">' . esc_html($v) . '</a>';
        case 'wa':   return '<a href="https://wa.me/' . esc_attr(preg_replace('/\D/', '', $v)) . '" target="_blank" rel="noopener">WhatsApp</a>';
    }
    return esc_html($v);
});

add_shortcode('llct_people', function () {
    $o = '<div class="llct-grid">';
    foreach ((array)llct_get('people') as $p) {
        $o .= '<div class="llct-card"><strong>' . esc_html($p['name']) . '</strong><br><span class="llct-mut">' . esc_html($p['role']) . '</span><br>'
            . '<a href="' . esc_attr(llct_tel($p['phone'])) . '">' . esc_html($p['phone']) . '</a><br>'
            . '<a href="mailto:' . esc_attr($p['email']) . '">' . esc_html($p['email']) . '</a></div>';
    }
    return $o . '</div>';
});

add_shortcode('llct_approvals', function () {
    $o = '<ul class="llct-list">';
    foreach ((array)llct_get('company.approvals') as $a) $o .= '<li><strong>' . esc_html($a['title']) . '</strong> — ' . esc_html($a['detail']) . '</li>';
    return $o . '</ul>';
});

add_shortcode('llct_products', function ($a) {
    $a = shortcode_atts(['site' => '', 'category' => ''], $a);
    $o = '<div class="llct-grid">';
    foreach ((array)llct_get('products') as $p) {
        if ($a['site'] && $p['site'] !== $a['site']) continue;
        if ($a['category'] && strcasecmp($p['category'], $a['category'])) continue;
        $o .= '<div class="llct-card"><span class="llct-tag">' . esc_html($p['category']) . '</span><h3>' . esc_html($p['name']) . '</h3><p>' . esc_html($p['summary']) . '</p><ul>';
        foreach ($p['points'] as $pt) $o .= '<li>' . esc_html($pt) . '</li>';
        $o .= '</ul><a href="' . esc_url($p['url']) . '">Learn more →</a></div>';
    }
    return $o . '</div>';
});

add_shortcode('llct_contact_form', function ($a) {
    $a = shortcode_atts(['interest' => 'General'], $a);
    $id = 'llctf' . wp_rand(1000, 9999);
    $wa = preg_replace('/\D/', '', (string)llct_get('contact.whatsapp'));
    ob_start(); ?>
<form id="<?= esc_attr($id) ?>" class="llct-form" action="/api/contact" method="post">
  <input type="hidden" name="interest" value="<?= esc_attr($a['interest']) ?>">
  <input type="hidden" name="ts" value="<?= time() ?>">
  <input type="hidden" name="page" value="">
  <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
  <p><label>Name *<br><input name="name" required maxlength="100"></label></p>
  <p><label>Company<br><input name="company" maxlength="120"></label></p>
  <p><label>Phone / WhatsApp *<br><input name="phone" type="tel" required maxlength="40"></label></p>
  <p><label>E-mail<br><input name="email" type="email" maxlength="120"></label></p>
  <p><label>Message<br><textarea name="message" rows="4" maxlength="3000"></textarea></label></p>
  <p><button type="submit">Send</button></p>
  <p class="llct-msg" role="status"></p>
</form>
<script>
(function(){var f=document.getElementById(<?= wp_json_encode($id) ?>),m=f.querySelector('.llct-msg');f.page.value=location.pathname;
f.addEventListener('submit',function(e){e.preventDefault();var b=f.querySelector('button');b.disabled=true;m.textContent='Sending…';
fetch(f.action,{method:'POST',body:new FormData(f),headers:{Accept:'application/json'}}).then(function(r){return r.json()}).then(function(j){
if(!j.ok)throw new Error(j.error||'failed');m.textContent='Thank you — we will get back to you shortly.';f.reset();})
.catch(function(err){m.innerHTML='Could not send right now. Please <a href="https://wa.me/<?= esc_js($wa) ?>" target="_blank" rel="noopener">message us on WhatsApp</a>.';})
.then(function(){b.disabled=false;});});})();
</script>
<?php return ob_get_clean();
});

// Version stamp at the bottom of every page, to check what is deployed (same version as the other LLCT sites)
add_action('wp_footer', function () {
    $f = defined('LLCT_VERSION_FILE') ? LLCT_VERSION_FILE : '/var/www/html/shared/api/VERSION';
    $v = is_readable($f) ? trim((string)file_get_contents($f)) : '';
    if ($v !== '') echo '<div class="llct-ver" style="text-align:center;font-size:12px;opacity:.6;padding:8px 0">v' . esc_html($v) . '</div>';
});

add_action('wp_head', function () {
    echo '<style>.llct-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}.llct-card{border:1px solid #e2e8f0;border-radius:10px;padding:16px}.llct-card h3{margin:.4em 0}.llct-tag{font-size:.75em;font-weight:600;color:#0b63ce;background:#e8f1fd;border-radius:20px;padding:2px 10px}.llct-mut{color:#64748b}.llct-form input,.llct-form textarea{width:100%;max-width:520px}</style>';
});
