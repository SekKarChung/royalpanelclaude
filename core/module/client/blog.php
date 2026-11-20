<?php
// Blog Page Controller

if (!function_exists('normalize_blog_datetime_iso')) {
    function normalize_blog_datetime_iso($raw)
    {
        if (empty($raw)) {
            return null;
        }

        $raw = trim((string)$raw);
        $formats = [
            'Y-m-d H:i:s',
            'Y.m.d H:i:s',
            DATE_ATOM,
            DATE_RFC3339,
        ];

        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat($format, $raw);
            if ($dt instanceof DateTime) {
                return $dt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format(DATE_ATOM);
            }
        }

        $timestamp = strtotime($raw);
        if ($timestamp !== false) {
            return date(DATE_ATOM, $timestamp);
        }

        return null;
    }
}

if (!function_exists('blog_excerpt')) {
    function blog_excerpt($content, $length = 160)
    {
        $content = (string)$content;
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($content)));
        if ($text === '') {
            return '';
        }

        $length = max(0, (int)$length);
        $strlen = function_exists('mb_strlen') ? 'mb_strlen' : 'strlen';
        $substr = function_exists('mb_substr') ? 'mb_substr' : 'substr';

        if ($length === 0 || $strlen($text) <= $length) {
            return $text;
        }

        return rtrim($substr($text, 0, $length - 3)) . '...';
    }
}

if (!function_exists('blog_absolute_url')) {
    function blog_absolute_url($url)
    {
        if (empty($url)) {
            return '';
        }

        if (preg_match('~^https?://~i', $url)) {
            return $url;
        }

        return rtrim(site_url(''), '/') . '/' . ltrim($url, '/');
    }
}

if (!function_exists('blog_filter_meta_array')) {
    function blog_filter_meta_array(array $meta)
    {
        return array_filter($meta, function ($value) {
            return !is_null($value) && $value !== '';
        });
    }
}

// Menu access check — block direct URL access when menu visibility is disabled
$menuStmt = $conn->prepare("SELECT * FROM menu WHERE tag = :tag ORDER BY menu_order ASC LIMIT 1");
$menuStmt->execute(["tag" => "blog"]);
$menuCheck = $menuStmt->fetch(PDO::FETCH_ASSOC);
if ($_SESSION["neira_userlogin"] != 1) {
    if (!(isset($menuCheck["status"]) && $menuCheck["status"] == 2)) {
        header("Location:" . site_url(''));
        exit();
    }
} else {
    if (!(isset($menuCheck["public"]) && $menuCheck["public"] == 2)) {
        header("Location:" . site_url(''));
        exit();
    }
}

// Redirect if no blogs exist
if ((string) route(1) === "" && countRow(["table" => "blogs"]) < 1) {
    header("Location:" . site_url(''));
    exit();
}

// User verification checks
if ($_SESSION["neira_userlogin"] == 1) {
    if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
        header("Location:" . site_url('verify/sms'));
        exit();
    }
    if ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
        header("Location:" . site_url('verify/mail'));
        exit();
    }
}

// Blog listing page
if ((string) route(1) === "") {
    $blogsBaseTitle = ($settings['site_name'] ?? '') ? ($settings['site_name'] . ' Blog') : ($languageArray["blog.title"] ?? 'Blog');

    // Pagination Logic
    $blogsPerPage = 9;
    $whereClause = "WHERE b.blog_status='published'";
    $params = [];

    // Search Filter
    if (isset($_GET['search']) && !empty($_GET['search'])) {
        $search = trim($_GET['search']);
        $whereClause .= " AND (b.blog_title LIKE :title_search OR b.blog_content LIKE :body_search)";
        $params[':title_search'] = $params[':body_search'] = '%' . $search . '%';
    }

    // Category Filter
    if (isset($_GET['category']) && !empty($_GET['category'])) {
        $category = trim($_GET['category']);
        // Filter by category slug or name
        $whereClause .= " AND bc.name = :category";
        $params[':category'] = $category;
    }

    // Count total unique published blogs matching criteria
    $countQuery = "SELECT COUNT(DISTINCT b.id)
                   FROM blogs b
                   LEFT JOIN blog_post_categories bpc ON b.id = bpc.post_id
                   LEFT JOIN blog_categories bc ON bpc.category_id = bc.id
                   $whereClause";

    try {
        $totalBlogsStmt = $conn->prepare($countQuery);
        $totalBlogsStmt->execute($params);
        $totalBlogs = $totalBlogsStmt->fetchColumn();
    } catch (Exception $e) {
        $totalBlogs = 0;
        // error_log($e->getMessage()); // Uncomment for debugging
    }

    $totalPages = max(1, (int)ceil($totalBlogs / $blogsPerPage));
    $currentPage = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
    if ($currentPage < 1) { $currentPage = 1; }
    if ($currentPage > $totalPages) { $currentPage = $totalPages; }
    $offset = ($currentPage - 1) * $blogsPerPage;

    // Sort Filter
    $sort = $_GET['sort'] ?? 'newest';
    $orderBy = "b.blog_created DESC";

    switch($sort) {
        case 'oldest':
            $orderBy = "b.blog_created ASC";
            break;
        case 'title':
            $orderBy = "b.blog_title ASC";
            break;
        case 'newest':
        default:
            $orderBy = "b.blog_created DESC";
            break;
    }

    // Fetch paginated blog posts with categories
    // We use GROUP_CONCAT to get categories in one row per post
    $query = "SELECT b.*, GROUP_CONCAT(bc.name SEPARATOR ',') as category_names
              FROM blogs b
              LEFT JOIN blog_post_categories bpc ON b.id = bpc.post_id
              LEFT JOIN blog_categories bc ON bpc.category_id = bc.id
              $whereClause
              GROUP BY b.id
              ORDER BY $orderBy
              LIMIT :limit OFFSET :offset";

    $blogList = [];
    try {
        $blogsQuery = $conn->prepare($query);
        foreach ($params as $key => $val) {
            $blogsQuery->bindValue($key, $val);
        }
        $blogsQuery->bindValue(':limit', $blogsPerPage, PDO::PARAM_INT);
        $blogsQuery->bindValue(':offset', $offset, PDO::PARAM_INT);
        $blogsQuery->execute();
        $blogList = $blogsQuery->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // error_log($e->getMessage()); // Uncomment for debugging
    }

    // Fetch featured posts (e.g., the 2 most recent)
    $featuredQuery = $conn->prepare("SELECT * FROM blogs WHERE blog_status='published' ORDER BY blog_created DESC LIMIT 2");
    $featuredQuery->execute();
    $featuredPosts = $featuredQuery->fetchAll(PDO::FETCH_ASSOC);

    // Fetch all categories for the filter dropdown (only those with published posts)
    $allCategories = [];
    try {
        // Use LEFT JOINs to prevent empty result if strict INNER JOIN fails unexpectedly
        $catQuery = "SELECT bc.*, COUNT(DISTINCT b.id) as post_count
                     FROM blog_categories bc
                     LEFT JOIN blog_post_categories bpc ON bc.id = bpc.category_id
                     LEFT JOIN blogs b ON bpc.post_id = b.id
                     WHERE b.blog_status = 'published'
                     GROUP BY bc.id
                     ORDER BY bc.name ASC";

        $allCategoriesQuery = $conn->query($catQuery);
        if ($allCategoriesQuery) {
            $allCategories = $allCategoriesQuery->fetchAll(PDO::FETCH_ASSOC);
        }

        // Fallback
        if (empty($allCategories)) {
             $fallbackQuery = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC");
             if ($fallbackQuery) {
                 $allCategories = $fallbackQuery->fetchAll(PDO::FETCH_ASSOC);
             }
        }
    } catch (Exception $e) {
         // Table might be missing or query error
        try {
             $fallbackQuery = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC");
             if ($fallbackQuery) {
                 $allCategories = $fallbackQuery->fetchAll(PDO::FETCH_ASSOC);
             }
        } catch (Exception $ex) {
            // Both failed
        }
    }

    $canonicalUrl = site_url('blog');
    if ($currentPage > 1) {
        $canonicalUrl = site_url('blog?page=' . $currentPage);
    }

    $pageTitle = $blogsBaseTitle;
    if ($currentPage > 1) {
        $pageTitle .= ' | Page ' . $currentPage;
    }

    $keywordPool = [];
    if (!empty($settings['site_keywords'])) {
        $keywordPool = array_merge($keywordPool, array_map('trim', explode(',', $settings['site_keywords'])));
    }
    foreach ($blogList as $postMetaSource) {
        if (!empty($postMetaSource['meta_keywords'])) {
            $keywordPool = array_merge($keywordPool, array_map('trim', explode(',', $postMetaSource['meta_keywords'])));
        }
    }
    $keywordPool = array_filter(array_unique($keywordPool));
    $metaKeywords = implode(', ', $keywordPool);

    $metaDescription = $settings['site_description'] ?? '';
    if ($metaDescription === '' && isset($blogList[0])) {
        $metaDescription = blog_excerpt($blogList[0]['meta_description'] ?? $blogList[0]['blog_content'] ?? '', 170);
    }
    if ($metaDescription !== '' && $currentPage > 1) {
        $metaDescription .= ' (Page ' . $currentPage . ')';
    }

    $primaryOgImage = '';
    if (!empty($blogList[0]['blog_image'])) {
        $primaryOgImage = blog_absolute_url($blogList[0]['blog_image']);
    } elseif (!empty($settings['site_logo'])) {
        $primaryOgImage = blog_absolute_url($settings['site_logo']);
    }

    $blogPostsSchema = [];
    $itemListElements = [];
    foreach ($blogList as $index => $postItem) {
        $postUrl = site_url('blog/' . $postItem['id']);
        $postDescription = blog_excerpt($postItem['meta_description'] ?? $postItem['blog_content'] ?? '', 180);
        $publishedIso = normalize_blog_datetime_iso($postItem['blog_created'] ?? '');

        $blogPostSchema = [
            '@type' => 'BlogPosting',
            'headline' => $postItem['blog_title'],
            'url' => $postUrl,
            'description' => $postDescription,
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $postUrl,
            ],
        ];
        if ($publishedIso) {
            $blogPostSchema['datePublished'] = $publishedIso;
            $blogPostSchema['dateModified'] = $publishedIso;
        }
        if (!empty($postItem['blog_image'])) {
            $blogPostSchema['image'] = blog_absolute_url($postItem['blog_image']);
        }

        $blogPostsSchema[] = $blogPostSchema;
        $itemListElements[] = [
            '@type' => 'ListItem',
            'position' => $offset + $index + 1,
            'url' => $postUrl,
            'name' => $postItem['blog_title'],
        ];
    }

    $blogEntity = [
        '@type' => 'Blog',
        'name' => $blogsBaseTitle,
        'description' => $metaDescription,
        'url' => $canonicalUrl,
    ];
    if (!empty($settings['site_name'])) {
        $blogEntity['publisher'] = [
            '@type' => 'Organization',
            'name' => $settings['site_name'],
        ];
        if (!empty($settings['site_logo'])) {
            $blogEntity['publisher']['logo'] = [
                '@type' => 'ImageObject',
                'url' => blog_absolute_url($settings['site_logo']),
            ];
        }
    }
    if ($primaryOgImage) {
        $blogEntity['image'] = $primaryOgImage;
    }
    if ($blogPostsSchema) {
        $blogEntity['blogPost'] = $blogPostsSchema;
    }

    $graph = [$blogEntity];

    if ($itemListElements) {
        $graph[] = [
            '@type' => 'ItemList',
            'itemListOrder' => 'https://schema.org/ItemListOrderDescending',
            'itemListElement' => $itemListElements,
        ];
    }

    $graph[] = [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $settings['site_name'] ?? 'Home',
                'item' => site_url(''),
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => 'Blog',
                'item' => $canonicalUrl,
            ],
        ],
    ];

    $structuredDataJson = json_encode([
        '@context' => 'https://schema.org',
        '@graph' => $graph,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $listingSeoData = blog_filter_meta_array([
        'title'               => $pageTitle,
        'description'         => $metaDescription,
        'keywords'            => $metaKeywords,
        'canonical'           => $canonicalUrl,
        'og_title'            => $pageTitle,
        'og_description'      => $metaDescription,
        'og_url'              => $canonicalUrl,
        'og_type'             => 'website',
        'og_image'            => $primaryOgImage,
        'og_site_name'        => $settings['site_name'] ?? null,
        'twitter_card'        => $primaryOgImage ? 'summary_large_image' : 'summary',
        'twitter_title'       => $pageTitle,
        'twitter_description' => $metaDescription,
        'twitter_image'       => $primaryOgImage,
        'structured_data'     => $structuredDataJson,
    ]);

    // Expose additional data to Twig via controllerData
    $GLOBALS['controllerData'] = array_merge(
        $GLOBALS['controllerData'] ?? [],
        $listingSeoData,
        [
            'featuredPosts' => $featuredPosts,
            'totalPages'    => (int)$totalPages,
            'currentPage'   => (int)$currentPage,
            'current_search' => $search ?? '',
            'current_category' => $category ?? '',
            'current_sort' => $sort ?? 'newest',
            'allCategories' => $allCategories
        ]
    );
}
// Single blog post page
else {
    $templateDir = "blogpost";
    $blogIdentifier = route(1);

    // Prepare query based on identifier type (ID or Slug)
    // Use GROUP_CONCAT to get categories
    $query = "SELECT b.*, GROUP_CONCAT(bc.name SEPARATOR ',') as category_names
              FROM blogs b
              LEFT JOIN blog_post_categories bpc ON b.id = bpc.post_id
              LEFT JOIN blog_categories bc ON bpc.category_id = bc.id
              WHERE b.blog_status='published' AND ";

    if (is_numeric($blogIdentifier)) {
        $query .= "b.id=:id GROUP BY b.id";
        $blogQuery = $conn->prepare($query);
        $blogQuery->execute(["id" => $blogIdentifier]);
    } else {
        $query .= "b.url=:url GROUP BY b.id";
        $blogQuery = $conn->prepare($query);
        $blogQuery->execute(["url" => $blogIdentifier]);
    }

    $blogPost = $blogQuery->fetch(PDO::FETCH_ASSOC);

    if ($blogPost) {
        $decodedFaqs = [];
        if (!empty($blogPost['faqs'])) {
            $decoded = json_decode($blogPost['faqs'], true);
            if (is_array($decoded)) {
                $decodedFaqs = $decoded;
            }
        }
        $blogPost['faqs'] = $decodedFaqs;
    } else {
        $templateDir = '404';
        require __DIR__ . '/404.php';
        return;
    }

    $postTitleBase = $blogPost['meta_title'] ? $blogPost['meta_title'] : $blogPost['blog_title'];
    $pageTitle = $postTitleBase;
    if (!empty($settings['site_name'])) {
        $pageTitle .= ' | ' . $settings['site_name'];
    }

    $canonicalUrl = site_url('blog/' . $blogPost['id']);
    $metaDescription = $blogPost['meta_description'] ?? '';
    if ($metaDescription === '') {
        $metaDescription = blog_excerpt($blogPost['blog_content'] ?? '', 170);
    }

    $metaKeywords = $blogPost['meta_keywords'] ?? '';
    if ($metaKeywords === '' && !empty($settings['site_keywords'])) {
        $metaKeywords = $settings['site_keywords'];
    }

    $primaryOgImage = $blogPost['blog_image'] ?? '';
    if ($primaryOgImage === '' && !empty($settings['site_logo'])) {
        $primaryOgImage = $settings['site_logo'];
    }
    $primaryOgImage = blog_absolute_url($primaryOgImage);

    $publishedIso = normalize_blog_datetime_iso($blogPost['blog_created'] ?? '');

    $publisherName = $settings['site_name'] ?? 'Publisher';
    $blogPostingSchema = [
        '@type' => 'BlogPosting',
        'headline' => $blogPost['blog_title'],
        'description' => $metaDescription,
        'url' => $canonicalUrl,
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id' => $canonicalUrl,
        ],
        'author' => [
            '@type' => 'Organization',
            'name' => $publisherName,
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => $publisherName,
        ],
    ];

    if (!empty($settings['site_logo'])) {
        $blogPostingSchema['publisher']['logo'] = [
            '@type' => 'ImageObject',
            'url' => blog_absolute_url($settings['site_logo']),
        ];
    }

    if ($publishedIso) {
        $blogPostingSchema['datePublished'] = $publishedIso;
        $blogPostingSchema['dateModified'] = $publishedIso;
    }

    if ($primaryOgImage) {
        $blogPostingSchema['image'] = [$primaryOgImage];
    }

    $breadcrumbs = [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $settings['site_name'] ?? 'Home',
                'item' => site_url(''),
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => 'Blog',
                'item' => site_url('blog'),
            ],
            [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $blogPost['blog_title'],
                'item' => $canonicalUrl,
            ],
        ],
    ];

    $structuredDataJson = json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            $blogPostingSchema,
            $breadcrumbs,
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    // Fetch recent posts for sidebar, etc.
    $recentBlogsQuery = $conn->prepare("SELECT * FROM blogs WHERE blog_status='published' AND id != :current_id ORDER BY blog_created DESC LIMIT 5");
    $recentBlogsQuery->execute(["current_id" => $blogPost['id']]);
    $blogList = $recentBlogsQuery->fetchAll(PDO::FETCH_ASSOC);

    // Fetch all categories for the sidebar (only those with published posts)
    $allCategories = [];
    try {
        // Attempt to fetch categories with post counts using JOINs
        // We use LEFT JOIN here to be safer, but filtering WHERE blog_status='published' makes it effectively an INNER join for posts
        // If you want to show empty categories too, remove the WHERE or change logic.
        // But the user wants valid categories.

        $catQuery = "SELECT bc.*, COUNT(DISTINCT b.id) as post_count
                     FROM blog_categories bc
                     LEFT JOIN blog_post_categories bpc ON bc.id = bpc.category_id
                     LEFT JOIN blogs b ON bpc.post_id = b.id
                     WHERE b.blog_status = 'published'
                     GROUP BY bc.id
                     ORDER BY bc.name ASC";

        $allCategoriesQuery = $conn->query($catQuery);
        if ($allCategoriesQuery) {
            $allCategories = $allCategoriesQuery->fetchAll(PDO::FETCH_ASSOC);
        }

        // If strict query returned nothing (e.g. no published posts linked), fallback to just listing categories
        if (empty($allCategories)) {
            $fallbackQuery = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC");
            if ($fallbackQuery) {
                $allCategories = $fallbackQuery->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } catch (Exception $e) {
        // Table might be missing or query error
        // Try super simple fallback
        try {
             $fallbackQuery = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC");
             if ($fallbackQuery) {
                 $allCategories = $fallbackQuery->fetchAll(PDO::FETCH_ASSOC);
             }
        } catch (Exception $ex) {
            // Both failed
        }
    }

    // Expose the post and recent list to Twig via controllerData
    $GLOBALS['controllerData'] = array_merge(
        $GLOBALS['controllerData'] ?? [],
        blog_filter_meta_array([
            'title'               => $pageTitle,
            'description'         => $metaDescription,
            'keywords'            => $metaKeywords,
            'canonical'           => $canonicalUrl,
            'og_title'            => $blogPost['blog_title'],
            'og_description'      => $metaDescription,
            'og_url'              => $canonicalUrl,
            'og_type'             => 'article',
            'og_image'            => $primaryOgImage,
            'og_site_name'        => $settings['site_name'] ?? null,
            'twitter_card'        => $primaryOgImage ? 'summary_large_image' : 'summary',
            'twitter_title'       => $blogPost['blog_title'],
            'twitter_description' => $metaDescription,
            'twitter_image'       => $primaryOgImage,
            'structured_data'     => $structuredDataJson,
        ]),
        [
            'post'     => $blogPost,
            'blogList' => $blogList,
            'allCategories' => $allCategories
        ]
    );
}
