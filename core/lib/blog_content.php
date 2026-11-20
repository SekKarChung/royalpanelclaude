<?php
/** Blog HTML cleaning shared by the admin editor and AI-generated posts. */

function blogSanitizeHtml(string $html): string
{
    // Strip dangerous tags, keep safe formatting
    $allowedTags = '<p><br><strong><b><em><i><u><s><del><ins><mark><sub><sup>'
        . '<h1><h2><h3><h4><h5><h6>'
        . '<ul><ol><li><dl><dt><dd>'
        . '<a><img><span><div><blockquote><pre><code><hr>'
        . '<table><thead><tbody><tfoot><tr><th><td><caption><colgroup><col>';
    $html = strip_tags($html, $allowedTags);

    // Route through the shared DOM sanitizer: it strips on*/
    // srcdoc/formaction, drops control bytes and validates every
    // URL attribute (quoted or unquoted) instead of relying on
    // strip_tags() attribute handling.
    require_once __DIR__ . "/theme_builder_html_sanitizer.php";
    try {
        return themeBuilderSanitizeCustomHtmlFragment($html);
    } catch (InvalidArgumentException $e) {
        return "";
    }
}

function blogStoreUpload(array $file, string $root): ?string
{
    $error = $file["error"] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) return null;
    if ($error !== UPLOAD_ERR_OK) throw new RuntimeException("Image upload failed. Check the file size and try again.");
    $info = @getimagesize($file["tmp_name"]);
    $extension = ["image/jpeg" => "jpg", "image/png" => "png", "image/gif" => "gif"][$info["mime"] ?? ""] ?? null;
    if ($extension === null) throw new RuntimeException("Only JPEG, PNG, and GIF images are allowed.");
    $directory = $root . "/images/blog";
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException("Cannot create the blog image directory.");
    }
    $path = "images/blog/" . bin2hex(random_bytes(16)) . "." . $extension;
    if (!move_uploaded_file($file["tmp_name"], $root . "/" . $path)) throw new RuntimeException("Cannot store the blog image.");
    return $path;
}

function blogSlugBase(string $slug): string
{
    $slug = mb_substr($slug, 0, 200);
    if ($slug === "") return "post";
    return is_numeric($slug) ? "post-" . $slug : $slug;
}

function blogAvailableSlug(PDO|LoggedPDO $conn, string $base): string
{
    $base = blogSlugBase($base);
    $lookup = $conn->prepare("SELECT 1 FROM blogs WHERE url=? LIMIT 1");
    $slug = $base;
    for ($suffix = 2; ; $suffix++) {
        $lookup->execute([$slug]);
        if (!$lookup->fetchColumn()) return $slug;
        $slug = $base . "-" . $suffix;
    }
}

function blogInsertWithSlug(PDO|LoggedPDO $conn, PDOStatement $insert, array $fields): bool
{
    $fields["url"] = blogAvailableSlug($conn, $fields["url"]);
    // A concurrent insert may have won this URL since the lookup.
    for ($attempt = 0; ; $attempt++) {
        try {
            return $insert->execute($fields);
        } catch (PDOException $e) {
            if ($attempt >= 3 || ($e->errorInfo[1] ?? null) != 1062 || !str_contains($e->getMessage(), "uq_blogs_url")) throw $e;
            $fields["url"] = mb_substr($fields["url"], 0, 200) . "-" . bin2hex(random_bytes(5));
        }
    }
}
