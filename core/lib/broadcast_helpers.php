<?php
declare(strict_types=1);

/**
 * Shared helpers for the broadcast (popup notification) feature.
 *
 * Used by the admin controller (core/module/admin/broadcasts.php) and the
 * client feed endpoint (core/module/client/broadcast.php) so validation,
 * sanitising and the "is this broadcast live?" rule live in one place.
 */

const BROADCAST_ICONS = ['info', 'success', 'warning', 'error', 'question'];
const BROADCAST_PRIORITIES = ['low', 'normal', 'high', 'urgent'];
const BROADCAST_POSITIONS = ['center', 'top', 'top-right', 'top-left', 'bottom-right'];
const BROADCAST_ANIMATIONS = ['fade', 'slide', 'zoom', 'bounce'];
const BROADCAST_BACKDROPS = ['dimmed', 'transparent', 'none'];
const BROADCAST_DURATIONS = [0, 3, 5, 10, 15, 30, 60];
const BROADCAST_TITLE_MAX = 120;
const BROADCAST_ACTION_TEXT_MAX = 30;
const BROADCAST_DESCRIPTION_MAX = 20000;
const BROADCAST_ALLPAGES_MAX = 225; // allPages is varchar(225)

if (!function_exists('broadcast_sanitize_html')) {
    /**
     * Reduce editor HTML to a small allow-list of formatting tags. Links keep
     * only http(s)/mailto targets and always open safely in a new tab.
     */
    function broadcast_sanitize_html(string $html): string
    {
        $html = trim($html);
        if ($html === '' || $html === '<p><br></p>') {
            return '';
        }

        $allowed = [
            'p' => [], 'br' => [], 'b' => [], 'strong' => [], 'i' => [], 'em' => [], 'u' => [],
            's' => [], 'strike' => [], 'span' => [], 'div' => [], 'ul' => [], 'ol' => [], 'li' => [],
            'h3' => [], 'h4' => [], 'h5' => [], 'blockquote' => [], 'small' => [], 'code' => [],
            'a' => ['href'], 'hr' => [],
        ];

        if (!class_exists('DOMDocument')) {
            $stripped = strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li>');
            return (string) preg_replace('/<(\w+)\s[^>]*>/', '<$1>', $stripped);
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="broadcast-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('broadcast-root');
        if (!$root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }

        $walk = static function (DOMNode $node) use (&$walk, $allowed, $doc): void {
            for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
                $child = $node->childNodes->item($i);
                if ($child === null) {
                    continue;
                }
                if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                    $node->removeChild($child);
                    continue;
                }
                if (!($child instanceof DOMElement)) {
                    continue;
                }
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'link', 'meta'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                $walk($child);
                if (!array_key_exists($tag, $allowed)) {
                    // Unwrap unknown tags but keep their text.
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    if (!in_array(strtolower($attr->name), $allowed[$tag], true)) {
                        $child->removeAttribute($attr->name);
                    }
                }
                if ($tag === 'a') {
                    $href = trim($child->getAttribute('href'));
                    if ($href === '' || !preg_match('#^(https?://|mailto:)#i', $href)) {
                        $child->removeAttribute('href');
                    } else {
                        $child->setAttribute('target', '_blank');
                        $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    }
                }
            }
        };
        $walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out);
    }
}

if (!function_exists('broadcast_plain_text')) {
    function broadcast_plain_text(string $html, int $limit = 0): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ' ', $html)), ENT_QUOTES, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($limit > 0 && mb_strlen($text) > $limit) {
            $text = rtrim(mb_substr($text, 0, $limit - 1)) . '…';
        }
        return $text;
    }
}

if (!function_exists('broadcast_parse_datetime')) {
    /** Accepts "Y-m-d\TH:i" (datetime-local) or "Y-m-d H:i[:s]"; returns "Y-m-d H:i:s" or null. */
    function broadcast_parse_datetime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $dt = DateTime::createFromFormat('!' . $format, $value);
            if ($dt && $dt->format($format) === $value) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        return null;
    }
}

if (!function_exists('broadcast_parse_date')) {
    function broadcast_parse_date(string $value): ?string
    {
        $value = trim($value);
        $dt = DateTime::createFromFormat('!Y-m-d', $value);
        return ($dt && $dt->format('Y-m-d') === $value) ? $value : null;
    }
}

if (!function_exists('broadcast_collect_input')) {
    /**
     * Validate and normalise a submitted broadcast form.
     *
     * @param array<string,mixed> $post
     * @param string[] $validPages page_get values that may be targeted
     * @return array{0: array<string,mixed>, 1: string[]} [data, errors]
     */
    function broadcast_collect_input(array $post, array $validPages, ?string $today = null): array
    {
        $errors = [];
        $today = $today ?? date('Y-m-d');
        $str = static fn (string $key): string => is_scalar($post[$key] ?? null) ? trim((string) $post[$key]) : '';
        $pick = static function (string $key, array $allowed, $default) use ($post) {
            $value = is_scalar($post[$key] ?? null) ? (string) $post[$key] : '';
            foreach ($allowed as $option) {
                if ((string) $option === $value) {
                    return $option;
                }
            }
            return $default;
        };

        $title = $str('title');
        if ($title === '') {
            $errors[] = 'Title is required.';
        } elseif (mb_strlen($title) > BROADCAST_TITLE_MAX) {
            $errors[] = 'Title must be ' . BROADCAST_TITLE_MAX . ' characters or fewer.';
        }

        $rawDescription = is_string($post['description'] ?? null) ? $post['description'] : '';
        if (strlen($rawDescription) > BROADCAST_DESCRIPTION_MAX) {
            $errors[] = 'Message is too long.';
            $rawDescription = substr($rawDescription, 0, BROADCAST_DESCRIPTION_MAX);
        }
        $description = broadcast_sanitize_html($rawDescription);
        if (broadcast_plain_text($description) === '') {
            $errors[] = 'Message content is required.';
        }

        $actionLink = $str('action_link');
        if ($actionLink !== '' && (!preg_match('#^https?://#i', $actionLink) || filter_var($actionLink, FILTER_VALIDATE_URL) === false)) {
            $errors[] = 'Button link must be a full http:// or https:// URL.';
            $actionLink = '';
        }

        $actionText = $str('action_text');
        if (mb_strlen($actionText) > BROADCAST_ACTION_TEXT_MAX) {
            $actionText = mb_substr($actionText, 0, BROADCAST_ACTION_TEXT_MAX);
        }

        $isAllPage = !empty($post['isAllPage']) ? '1' : '0';
        $pages = [];
        if (isset($post['allPages']) && is_array($post['allPages'])) {
            foreach ($post['allPages'] as $page) {
                if (is_scalar($page) && in_array((string) $page, $validPages, true) && !in_array((string) $page, $pages, true)) {
                    $pages[] = (string) $page;
                }
            }
        }
        if ($isAllPage === '0' && $pages === []) {
            $errors[] = 'Select at least one target page, or enable "Display on all pages".';
        }
        $allPages = json_encode($isAllPage === '1' ? [] : $pages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen((string) $allPages) > BROADCAST_ALLPAGES_MAX) {
            $errors[] = 'Too many pages selected; pick fewer pages or show it on all pages.';
        }

        $expiry = broadcast_parse_date($str('expiry_date'));
        if ($expiry === null) {
            $errors[] = 'A valid expiry date is required.';
        } elseif ($expiry < $today) {
            $errors[] = 'Expiry date must be today or later.';
        }

        $startRaw = $str('start_date');
        $start = broadcast_parse_datetime($startRaw);
        if ($startRaw !== '' && $start === null) {
            $errors[] = 'Start date is not a valid date and time.';
        }
        if ($start !== null && $expiry !== null && substr($start, 0, 10) > $expiry) {
            $errors[] = 'Start date must be on or before the expiry date.';
        }

        $data = [
            'title' => $title,
            'description' => $description,
            'action_link' => $actionLink,
            'action_text' => $actionText,
            'expiry_date' => $expiry ?? '',
            'isAllUser' => $pick('isAllUser', ['0', '1'], '0'),
            'isAllPage' => $isAllPage,
            'allPages' => (string) $allPages,
            'icon' => $pick('icon', BROADCAST_ICONS, 'info'),
            'priority' => $pick('priority', BROADCAST_PRIORITIES, 'normal'),
            'start_date' => $start,
            'display_duration' => (int) $pick('display_duration', BROADCAST_DURATIONS, 0),
            'position' => $pick('position', BROADCAST_POSITIONS, 'center'),
            'animation' => $pick('animation', BROADCAST_ANIMATIONS, 'fade'),
            'sound_alert' => !empty($post['sound_alert']) ? 1 : 0,
            'backdrop_style' => $pick('backdrop_style', BROADCAST_BACKDROPS, 'dimmed'),
            'status' => (($post['save_mode'] ?? '') === 'draft') ? '0' : $pick('status', ['1', '0'], '1'),
        ];

        return [$data, $errors];
    }
}

if (!function_exists('broadcast_state')) {
    /**
     * Effective state of a broadcast: draft (switched off), scheduled (start in
     * the future), expired (past expiry date) or live.
     *
     * @param array<string,mixed> $row
     */
    function broadcast_state(array $row, ?int $now = null): string
    {
        $now = $now ?? time();
        if ((string) ($row['status'] ?? '0') !== '1') {
            return 'draft';
        }
        $expiry = (string) ($row['expiry_date'] ?? '');
        if ($expiry !== '' && $expiry < date('Y-m-d', $now)) {
            return 'expired';
        }
        $start = (string) ($row['start_date'] ?? '');
        if ($start !== '' && strtotime($start) !== false && strtotime($start) > $now) {
            return 'scheduled';
        }
        return 'live';
    }
}

if (!function_exists('broadcast_flash')) {
    function broadcast_flash(string $type, string $message): void
    {
        $_SESSION['admin_flash']['broadcasts'] = ['type' => $type === 'success' ? 'success' : 'error', 'text' => $message];
    }

    /** @return array{type:string,text:string}|null */
    function broadcast_take_flash(): ?array
    {
        $flash = $_SESSION['admin_flash']['broadcasts'] ?? null;
        unset($_SESSION['admin_flash']['broadcasts']);
        return is_array($flash) && isset($flash['text']) ? $flash : null;
    }
}
