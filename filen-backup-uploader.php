<?php
/**
 * Plugin Name: Filen Backup Uploader (v6 VÉGLEGESEN JAVÍTOTT)
 * Description: WordPress mentések feltöltése Filen-re - metadata encryption javítás
 * Version: 6.2.0
 * Author: MinekNeked + ChatGPT + Claude
 * License: GPL-2.0+
 */
if (!defined('ABSPATH')) { exit; }

/** --- Állandók --- */
const FBU_OPT   = 'fbu_v6_settings';
const FBU_MENU  = 'filen-backup-uploader';
const FBU_CHUNK = 1048576;     // 1 MiB

/** Aktiválás */
register_activation_hook(__FILE__, function () {
    $defaults = [
        'api_base'     => 'https://gateway.filen.io/v3',
        'api_key'      => '',
        'master_key'   => '',
        'private_key'  => '',
        'parent_uuid'  => '',
        'timeout'      => 60,
        'retries'      => 3,
        'debug_log'    => 1,
    ];
    if (!get_option(FBU_OPT)) add_option(FBU_OPT, $defaults);
});

/** Admin menü */
add_action('admin_menu', function () {
    add_options_page('Filen Backup Uploader', 'Filen Backup Uploader', 'manage_options', FBU_MENU, 'fbu_render_settings_page');
});

/** Beállítási oldal */
function fbu_render_settings_page() {
    if (!current_user_can('manage_options')) return;
    $o = get_option(FBU_OPT, []);

    if (isset($_POST['fbu_save']) && check_admin_referer('fbu_save')) {
        $o['api_base']     = sanitize_text_field($_POST['api_base'] ?? '');
        if (!empty($_POST['api_key']))     $o['api_key']     = trim((string)$_POST['api_key']);
        if (!empty($_POST['master_key']))  $o['master_key']  = strtolower(trim((string)$_POST['master_key']));
        if (!empty($_POST['private_key'])) $o['private_key'] = trim((string)$_POST['private_key']);
        $o['parent_uuid'] = sanitize_text_field($_POST['parent_uuid'] ?? '');
        $o['timeout']     = max(10, intval($_POST['timeout'] ?? 60));
        $o['retries']     = max(0, intval($_POST['retries'] ?? 3));
        $o['debug_log']   = !empty($_POST['debug_log']) ? 1 : 0;
        update_option(FBU_OPT, $o);
        echo '<div class="updated"><p>Beállítások elmentve.</p></div>';
    }

    ?>
    <div class="wrap">
      <h1>Filen Backup Uploader (VÉGLEGESEN JAVÍTOTT)</h1>
      <div class="notice notice-success">
        <p><strong>✅ JAVÍTOTT VERZIÓ:</strong> Metadata encryption és nameHashed helyesen implementálva!</p>
      </div>
      <p>Az adataidat a Filen webes felületről szerezheted meg (F12 → Application → Local Storage → filen.io)</p>
      <form method="post">
        <?php wp_nonce_field('fbu_save'); ?>
        <table class="form-table">
          <tr><th><label for="api_base">Filen API bázis</label></th>
              <td><input class="regular-text" id="api_base" name="api_base" value="<?php echo esc_attr($o['api_base'] ?? ''); ?>"></td></tr>
          <tr><th><label for="api_key">API kulcs</label></th>
              <td><input class="regular-text" id="api_key" name="api_key" type="password" value="<?php echo esc_attr($o['api_key'] ?? ''); ?>"></td></tr>
          <tr><th><label for="master_key">Master key (64 hex karakter)</label></th>
              <td><input class="regular-text" id="master_key" name="master_key" value="<?php echo esc_attr($o['master_key'] ?? ''); ?>"></td></tr>
          <tr><th><label for="private_key">Private Key (base64)</label></th>
              <td><textarea id="private_key" name="private_key" rows="6" cols="80"><?php echo esc_textarea($o['private_key'] ?? ''); ?></textarea></td></tr>
          <tr><th><label for="parent_uuid">Szülő mappa UUID (üres = baseFolder)</label></th>
              <td><input class="regular-text" id="parent_uuid" name="parent_uuid" value="<?php echo esc_attr($o['parent_uuid'] ?? ''); ?>"></td></tr>
          <tr><th><label for="timeout">HTTP timeout (mp)</label></th>
              <td><input id="timeout" name="timeout" type="number" min="10" step="5" value="<?php echo intval($o['timeout'] ?? 60); ?>"></td></tr>
          <tr><th><label for="debug_log">Debug log</label></th>
              <td><label><input type="checkbox" id="debug_log" name="debug_log" <?php checked(!empty($o['debug_log'])); ?>> bekapcsolva</label></td></tr>
        </table>
        <p class="submit"><button class="button button-primary" name="fbu_save">Mentés</button></p>
      </form>

      <hr><h2>Kézi teszt feltöltés</h2>
      <form method="post">
        <?php wp_nonce_field('fbu_test'); ?>
        <input class="regular-text" name="fbu_test_file" placeholder="/var/www/html/wp-content/backups/teszt.zip">
        <p class="submit"><button class="button">Teszt feltöltés</button></p>
      </form>

      <?php
      if (isset($_POST['fbu_test']) || isset($_POST['fbu_test_file'])) {
          if (check_admin_referer('fbu_test')) {
              $file = trim((string)($_POST['fbu_test_file'] ?? ''));
              $res = fbu_upload_file_v6($file);
              if (is_wp_error($res)) {
                  echo '<div class="error"><p>Hiba: '.esc_html($res->get_error_message()).'</p></div>';
              } else {
                  echo '<div class="updated"><p>Siker: '.esc_html(basename($file)).' feltöltve.</p></div>';
              }
          }
      }
      ?>
    </div>
    <?php
}

/** Fő feltöltő VÉGLEGESEN JAVÍTOTT VERZIÓ */
function fbu_upload_file_v6(string $path) {
    $o = get_option(FBU_OPT, []);
    if (empty($o['api_base']) || empty($o['api_key']) || empty($o['master_key'])) {
        return new WP_Error('fbu_cfg', 'Hiányzik az API bázis / API kulcs / master key.');
    }
    if (!is_readable($path)) {
        return new WP_Error('fbu_nofile', 'Érvénytelen fájlútvonal.');
    }

    // Parent UUID
    $parent = trim((string)($o['parent_uuid'] ?? ''));
    if ($parent === '') {
        // Ha megadtad a base folder UUID-t az adataidból, használjuk azt
        $parent = '947309d7-b8c2-4c33-9e0d-d1bdc7d221b0';
    }

    // Előkészítés
    $uuid      = fbu_uuid_v4();
    $uploadKey = fbu_rand_ascii(32);
    $rm        = fbu_rand_ascii(32);
    $fileKey   = fbu_rand_ascii(32);
    $chunksUploaded = 0;
    $ingestHost     = 'https://ingest.filen.io';

    $fh = fopen($path, 'rb');
    if (!$fh) return new WP_Error('fbu_open', 'Nem sikerült megnyitni a fájlt.');

    // Chunkolás és feltöltés
    $index = 0;
    while (!feof($fh)) {
        $plain = fread($fh, FBU_CHUNK);
        if ($plain === '' || $plain === false) break;

        $enc = fbu_encrypt_chunk_aes_gcm($plain, $fileKey);
        if (is_wp_error($enc)) {
            fclose($fh);
            return $enc;
        }

        $hashHex = hash('sha512', $enc);

        $url = $ingestHost . '/v3/upload'
            . '?uuid='      . rawurlencode($uuid)
            . '&index='     . $index
            . '&parent='    . rawurlencode($parent)
            . '&uploadKey=' . rawurlencode($uploadKey)
            . '&hash='      . $hashHex;

        $resp = fbu_http_post_raw($url, $enc, $o);
        if (is_wp_error($resp)) {
            fclose($fh);
            return $resp;
        }

        $chunksUploaded++;
        $index++;
    }
    fclose($fh);

    if ($chunksUploaded === 0) {
        return new WP_Error('fbu_empty', 'Üres fájl.');
    }

    // Lezárás
    $filename = basename($path);
    $fsize    = filesize($path);
    $mime     = 'application/octet-stream';
    $now      = round(microtime(true) * 1000);

    // Metadata
    $metadataObj = [
        'name'         => $filename,
        'size'         => $fsize,
        'mime'         => $mime,
        'key'          => $fileKey,
        'lastModified' => $now,
        'creation'     => $now
    ];

    $metadataEnc = fbu_encrypt_metadata(json_encode($metadataObj, JSON_UNESCAPED_SLASHES), $o['master_key']);
    if ($metadataEnc === '') {
        return new WP_Error('fbu_meta', 'Metadata titkosítás sikertelen.');
    }

    $nameEnc = fbu_encrypt_metadata($filename, $o['master_key']);
    $sizeEnc = fbu_encrypt_metadata((string)$fsize, $o['master_key']);

    if ($nameEnc === '' || $sizeEnc === '') {
        return new WP_Error('fbu_meta2', 'Név/méret titkosítás sikertelen.');
    }

    // nameHashed helyes generálása
    $nameHashed = fbu_hash_filename($filename);

    $donePayload = [
        'uuid'       => $uuid,
        'name'       => $nameEnc,
        'nameHashed' => $nameHashed,
        'size'       => $sizeEnc,
        'chunks'     => $chunksUploaded,
        'mime'       => $mime,
        'rm'         => $rm,
        'metadata'   => $metadataEnc,
        'version'    => 2,
        'uploadKey'  => $uploadKey,
        'parent'     => $parent
    ];

    if (fbu_dbg($o)) {
        error_log('VÉGSŐ nameHashed: ' . $nameHashed);
        error_log('Name encrypted: ' . $nameEnc);
        error_log('Done payload: ' . json_encode($donePayload, JSON_PRETTY_PRINT));
    }

    $done = fbu_http_post_json(rtrim($o['api_base'], '/').'/upload/done', $donePayload, $o);

    if (is_wp_error($done)) {
        if (fbu_dbg($o)) {
            error_log('Upload done hiba: ' . print_r($done, true));
        }
        return $done;
    }

    error_log('✅ Filen upload sikeres: ' . $filename . ' (UUID: ' . $uuid . ')');
    return true;
}

/** nameHashed helyes implementálása */
function fbu_hash_filename(string $filename): string {
    // SHA-512 → hex → SHA-1 (mint a Rust kódban)
    $sha512Hash = hash('sha512', $filename);
    $sha1Hash = sha1($sha512Hash);
    return $sha1Hash;
}

/** HTTP segédek */
function fbu_http_headers_auth(array $o, array $extra = []) {
    return array_merge([
        'Authorization' => 'Bearer '.$o['api_key'],
    ], $extra);
}

function fbu_http_post_json(string $url, array $body, array $o) {
    $resp = wp_remote_post($url, [
        'headers' => fbu_http_headers_auth($o, ['Content-Type' => 'application/json']),
        'body'    => wp_json_encode($body),
        'timeout' => intval($o['timeout'] ?? 60),
    ]);

    if (is_wp_error($resp)) return $resp;

    $code = wp_remote_retrieve_response_code($resp);
    $body = wp_remote_retrieve_body($resp);
    $json = json_decode($body, true);

    if (fbu_dbg($o) && $code != 200) {
        error_log('Response: ' . $body);
    }

    if ($code < 200 || $code >= 300) {
        return new WP_Error('fbu_http', 'HTTP '.$code.' hiba: '.$body);
    }

    if (isset($json['status']) && $json['status'] === false) {
        return new WP_Error('fbu_api', $json['message'] ?? 'API hiba');
    }

    return $json ?: [];
}

function fbu_http_post_raw(string $url, string $binary, array $o) {
    $resp = wp_remote_post($url, [
        'headers' => fbu_http_headers_auth($o, ['Content-Type' => 'application/octet-stream']),
        'body'    => $binary,
        'timeout' => intval($o['timeout'] ?? 60),
    ]);

    if (is_wp_error($resp)) return $resp;

    $code = wp_remote_retrieve_response_code($resp);
    if ($code < 200 || $code >= 300) {
        return new WP_Error('fbu_http', 'HTTP '.$code);
    }

    return json_decode(wp_remote_retrieve_body($resp), true) ?: [];
}

function fbu_dbg(array $o): bool {
    return !empty($o['debug_log']);
}

/** Kriptó segédek */
function fbu_encrypt_chunk_aes_gcm(string $plain, string $key) {
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return new WP_Error('fbu_enc', 'Chunk titkosítás sikertelen.');
    }
    return $iv . $cipher . $tag;
}

/** ✅ KRITIKUS JAVÍTÁS: metadata encryption verzió-függő implementáció */
function fbu_encrypt_metadata(string $plaintext, string $masterHex) {
    // Master key tisztítása és validálása
    $masterClean = preg_replace('/[^0-9a-f]/i', '', $masterHex);

    // Automatikus verzió detektálás a master key hossza alapján
    if (strlen($masterClean) === 64) {
        // 64 hex karakter = 32 byte = verzió 003
        return fbu_encrypt_metadata_v3($plaintext, $masterClean);
    } else {
        // Minden más = verzió 002 (PBKDF2-vel)
        return fbu_encrypt_metadata_v2($plaintext, $masterClean);
    }
}

/** Verzió 002 metadata encryption (PBKDF2) */
function fbu_encrypt_metadata_v2(string $plaintext, string $masterHex) {
    $master = hex2bin($masterHex);
    if ($master === false || strlen($master) === 0) return '';

    // PBKDF2 key derivation (mint a dokumentációban)
    $key = hash_pbkdf2('sha512', $master, $master, 1, 32, true);
    $ivStr = fbu_rand_ascii(12);
    $iv = $ivStr; // UTF-8 string as IV
    $tag = '';

    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) return '';

    $ct = base64_encode($cipher . $tag);
    return '002' . $ivStr . $ct;
}

/** Verzió 003 metadata encryption (direkt hex key) */
function fbu_encrypt_metadata_v3(string $plaintext, string $masterHex) {
    if (strlen($masterHex) !== 64) return ''; // Csak 64 hex karakter

    $keyBuffer = hex2bin($masterHex);
    if ($keyBuffer === false) return '';

    $ivBuffer = random_bytes(12);
    $tag = '';

    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $keyBuffer, OPENSSL_RAW_DATA, $ivBuffer, $tag);
    if ($cipher === false) return '';

    $ct = base64_encode($cipher . $tag);
    return '003' . bin2hex($ivBuffer) . $ct;
}

/** Util */
function fbu_uuid_v4(): string {
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

function fbu_rand_ascii(int $len): string {
    $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $out='';
    for($i=0;$i<$len;$i++) {
        $out.=$alphabet[random_int(0, strlen($alphabet)-1)];
    }
    return $out;
}
?>
