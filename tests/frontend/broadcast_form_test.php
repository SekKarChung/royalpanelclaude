<?php
declare(strict_types=1);

function site_url(string $route): string { return '/' . $route; }
set_error_handler(static function (int $severity, string $message): void { throw new ErrorException($message, 0, $severity); });

function renderBroadcastForm(bool $editing): DOMXPath
{
    $broadcastEditing = $editing;
    $_SESSION['csrf_token'] = 'token" data-injected="yes';
    $pages = [
        ['page_get' => 'home', 'page_name' => 'Home'],
        ['page_get' => 'services" data-injected="yes', 'page_name' => 'Services'],
    ];
    $notifData = [
        'id' => '7" data-injected="yes', 'title' => 'Saved "title"', 'icon' => 'warning', 'priority' => 'urgent',
        'description' => '<b>Saved description</b>', 'action_link' => 'https://example.com/', 'action_text' => 'Visit',
        'isAllPage' => 0, 'allPages' => json_encode([$pages[1]['page_get']]), 'isAllUser' => 1,
        'position' => 'top', 'animation' => 'fade', 'backdrop_style' => 'dimmed',
        'start_date' => '2026-11-11 12:30:00', 'expiry_date' => '2027-11-11',
        'display_duration' => 10, 'sound_alert' => 1, 'status' => 0,
    ];
    ob_start();
    require __DIR__ . '/../../core/temp/admin/broadcast_form.php';
    $html = ob_get_clean();
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>');
    libxml_clear_errors(); libxml_use_internal_errors($previous);
    return new DOMXPath($doc);
}
function node(DOMXPath $dom, string $query): DOMElement
{
    $list = $dom->query($query);
    if ($list === false || $list->length !== 1 || !($list->item(0) instanceof DOMElement)) throw new RuntimeException('Expected one element: ' . $query);
    return $list->item(0);
}
foreach (['createbroadcasts.php' => 'false', 'editbroadcasts.php' => 'true'] as $file => $mode) {
    $source = file_get_contents(__DIR__ . '/../../core/temp/admin/' . $file);
    if (substr_count($source, "include __DIR__ . '/broadcast_form.php'") !== 1 || !str_contains($source, '$broadcastEditing = ' . $mode)) throw new RuntimeException('Screen does not include the correct shared form: ' . $file);
}
foreach ([false, true] as $editing) {
    $dom = renderBroadcastForm($editing);
    $form = node($dom, '//form');
    if ($form->getAttribute('action') !== ($editing ? '/admin/broadcasts/edit' : '/admin/broadcasts/new') || $form->getAttribute('id') !== ($editing ? 'editBroadcastForm' : 'createBroadcastForm')) throw new RuntimeException('Wrong form target');
    if (node($dom, '//input[@name="csrf_token"]')->getAttribute('value') !== 'token" data-injected="yes' || $dom->query('//*[@data-injected]')->length !== 0) throw new RuntimeException('Attribute escaping failed');
    if (node($dom, '//select[@name="icon"]/option[@selected]')->getAttribute('value') !== ($editing ? 'warning' : 'info')) throw new RuntimeException('Wrong selected icon');
    if (node($dom, '//select[@name="priority"]/option[@selected]')->getAttribute('value') !== ($editing ? 'urgent' : 'normal')) throw new RuntimeException('Wrong selected priority');
    if (node($dom, '//select[@name="status"]/option[@selected]')->getAttribute('value') !== ($editing ? '0' : '1')) throw new RuntimeException('Wrong selected status');
    if (node($dom, '//input[@id="isAllPage"]')->hasAttribute('checked') === $editing) throw new RuntimeException('Wrong page scope');
    $selectedPage = node($dom, '//input[@name="allPages[]" and @value=\'services" data-injected="yes\']');
    if ($selectedPage->hasAttribute('checked') !== $editing) throw new RuntimeException('Wrong selected page');
    if ($editing) {
        if (node($dom, '//input[@name="id"]')->getAttribute('value') !== '7" data-injected="yes') throw new RuntimeException('Wrong ID');
        if (node($dom, '//input[@name="title"]')->getAttribute('value') !== 'Saved "title"') throw new RuntimeException('Wrong title');
        if (node($dom, '//textarea[@name="description"]')->textContent !== '<b>Saved description</b>') throw new RuntimeException('Wrong description');
        if (!node($dom, '//input[@name="sound_alert"]')->hasAttribute('checked')) throw new RuntimeException('Wrong sound setting');
    } elseif ($dom->query('//input[@name="id"]')->length !== 0) throw new RuntimeException('Create form has an ID');
}
echo "Broadcast form checks passed\n";
