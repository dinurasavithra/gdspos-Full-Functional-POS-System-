<?php
// OmniPOS Multi-Language Helper (English, Sinhala, Tamil)

function current_lang(): string
{
    if (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], SUPPORTED_LANGS, true)) {
        return $_SESSION['lang'];
    }
    if (!empty($_COOKIE['omnipos_lang']) && in_array($_COOKIE['omnipos_lang'], SUPPORTED_LANGS, true)) {
        $_SESSION['lang'] = $_COOKIE['omnipos_lang'];
        return $_COOKIE['omnipos_lang'];
    }
    $def = get_setting('default_lang', 'en');
    return in_array($def, SUPPORTED_LANGS, true) ? $def : 'en';
}

function set_lang(string $lang): void
{
    if (!in_array($lang, SUPPORTED_LANGS, true)) {
        return;
    }
    $_SESSION['lang'] = $lang;
    setcookie('omnipos_lang', $lang, time() + 86400 * 365, '/');
    if (is_logged_in()) {
        $stmt = db()->prepare("UPDATE users SET preferred_lang = ? WHERE id = ?");
        $stmt->execute([$lang, current_user()['id']]);
    }
    load_translations($lang);
}

function load_translations(?string $lang = null): array
{
    global $LANG_STRINGS;
    $lang = $lang ?: current_lang();
    $enFile = ROOT_PATH . '/lang/en.php';
    $base = file_exists($enFile) ? require $enFile : [];
    if ($lang !== 'en') {
        $file = ROOT_PATH . '/lang/' . $lang . '.php';
        if (file_exists($file)) {
            $override = require $file;
            $base = array_merge($base, $override);
        }
    }
    $LANG_STRINGS = $base;
    return $LANG_STRINGS;
}

function __(string $key, ?string $fallback = null): string
{
    global $LANG_STRINGS;
    if (!isset($LANG_STRINGS)) {
        load_translations();
    }
    return $LANG_STRINGS[$key] ?? ($fallback ?? $key);
}

function lang_label(string $code): string
{
    return match ($code) {
        'si' => 'සිංහල',
        'ta' => 'தமிழ்',
        default => 'English',
    };
}
