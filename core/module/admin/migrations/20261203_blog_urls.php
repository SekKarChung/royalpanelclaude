<?php
require_once __DIR__ . "/../../../lib/blog_content.php";
require_once __DIR__ . "/index_cleanup_helpers.php";

function migration_20261203_blog_urls(PDO $conn): void
{
    if (indexMatches($conn, "blogs", "uq_blogs_url", ["url"], true)) return;
    // Group using the column collation. Keep the earliest published post at each shared URL.
    $rows = $conn->query("SELECT b.id, b.url, k.keep_id FROM blogs b JOIN
        (SELECT url, COALESCE(MIN(CASE WHEN blog_status='published' THEN id END), MIN(id)) AS keep_id
         FROM blogs GROUP BY url) k ON b.url=k.url ORDER BY b.id")->fetchAll(PDO::FETCH_ASSOC);
    $update = $conn->prepare("UPDATE blogs SET url=? WHERE id=? AND url=?");
    $conn->beginTransaction();
    try {
        foreach ($rows as $row) {
            $url = (string) $row["url"];
            if ($url !== "" && !is_numeric($url) && $row["id"] == $row["keep_id"]) continue;
            $update->execute([blogAvailableSlug($conn, $url), $row["id"], $url]);
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollBack();
        throw $e;
    }
    $conn->exec("ALTER TABLE blogs ADD UNIQUE KEY uq_blogs_url (url)");
}
