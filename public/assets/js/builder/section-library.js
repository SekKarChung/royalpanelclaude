(function () {
  "use strict";

  var GROUPS = [
    { id: "hero", label: "Hero banners", goals: ["attention"] },
    { id: "proof", label: "Reviews & trust", goals: ["trust"] },
    { id: "services", label: "Services & prices", goals: ["sell"] },
    { id: "stats", label: "Numbers & stats", goals: ["trust"] },
    { id: "faq", label: "FAQ", goals: ["help", "trust"] },
    { id: "contact", label: "Contact & support", goals: ["help"] },
    { id: "dashboard", label: "Account & ordering", goals: ["help", "trust"] },
    { id: "content", label: "News & content", goals: ["attention"] },
    { id: "basics", label: "Basic elements", goals: ["basics"] },
    { id: "developer", label: "Developer tools", goals: ["basics"] }
  ];

  // [id, label, groupId, previewKind, keywords]
  var ENTRIES = [
    // ---------------------------------------------------------------- hero
    ["hero-section", "Welcome banner", "hero", "hero",
      "hero banner welcome headline introduction get started"],
    ["section-hero-spotlight", "Spotlight hero", "hero", "hero-spotlight",
      "hero spotlight headline actions preview mockup welcome start"],
    ["template-dashboard-hero", "Welcome & numbers", "hero", "hero-stats",
      "hero banner dashboard welcome statistics"],
    ["announcement-banner", "Announcement", "hero", "announcement",
      "announcement alert promotion notice banner"],
    ["section-account-help", "Account help", "hero", "auth",
      "account help login sign in password form"],
    ["section-signup-intro", "Signup introduction", "hero", "auth",
      "signup introduction register join create account"],
    ["section-header-promo", "Top promo strip", "hero", "announcement",
      "top promo strip header announcement offer banner"],
    ["section-error-hero", "Page not found", "hero", "error",
      "404 error not found missing page back dashboard"],
    ["section-cta-band", "Call to action band", "hero", "cta-band",
      "call to action cta band contact get started banner"],
    ["section-welcome-panel", "Account welcome", "hero", "welcome",
      "dashboard welcome account hello overview quick actions"],
    ["section-bonus-banner", "Bonus promo", "hero", "promo",
      "bonus promo offer discount reward top up banner"],

    // --------------------------------------------------------------- proof
    ["section-testimonials", "Customer reviews", "proof", "reviews",
      "reviews testimonials customers rating stars feedback proof"],
    ["section-trust-badges", "Trust badges", "proof", "trust",
      "trust badges safe secure guarantee protection proof"],

    // ------------------------------------------------------------ services
    ["feature-cards-row", "Feature cards", "services", "features",
      "features benefits services three cards"],
    ["section-bento-features", "Bento features", "services", "bento",
      "bento features benefits preview grid services"],
    ["template-pricing-table", "Pricing table", "services", "pricing",
      "pricing price plans packages cost rates table"],
    ["section-pricing-plans", "Pricing plans", "services", "pricing",
      "pricing plans price packages cost plans featured"],
    ["services-preview", "Services preview", "services", "services-list",
      "services catalog catalogue prices list"],
    ["template-services-grid", "Services grid", "services", "services-grid",
      "services catalog catalogue grid cards"],
    ["section-media-checklist", "Product preview and checklist", "services",
      "media-check", "preview checklist benefits dashboard product services"],
    ["section-affiliate-tiers", "Commission tiers", "services", "tiers",
      "commission tiers affiliate referral earn percentages"],
    ["section-reseller-compare", "Child panel comparison", "services",
      "compare", "compare child panel reseller plans features"],
    ["section-service-benefits", "Service discovery", "services", "checks",
      "service discovery services login signup benefits checklist"],
    ["section-platform-showcase", "Platform coverage showcase", "services",
      "platforms",
      "platform coverage showcase instagram tiktok youtube telegram services"],
    ["section-reseller-benefits", "Reseller & agency perks", "services",
      "features",
      "reseller agency perks wholesale child-panels affiliates api"],
    ["section-reseller-guide", "Reseller introduction", "services", "steps",
      "reseller introduction child-panels"],

    // --------------------------------------------------------------- stats
    ["stats-banner", "Highlight numbers", "stats", "stats",
      "stats statistics numbers counters metrics trust"],
    ["template-stats-banner", "Number cards", "stats", "stats-cards",
      "stats statistics numbers counters metrics"],
    ["section-stats-ribbon", "Results ribbon", "stats", "ribbon",
      "results ribbon numbers statistics metrics strip"],
    ["stats-row-preset", "Account numbers", "stats", "ribbon",
      "account dashboard balance spending orders statistics numbers"],
    ["section-trust-guarantees", "Service guarantees", "stats", "trust",
      "service guarantees refill protection security privacy trust"],
    ["section-account-highlights", "Account highlights", "stats",
      "stats-cards",
      "account highlights dashboard numbers metrics stats overview"],

    // ----------------------------------------------------------------- faq
    ["faq-accordion", "FAQ accordion", "faq", "faq",
      "faq question questions answers help support"],
    ["section-faq-split", "Questions and answers", "faq", "faq-split",
      "questions answers faq help support split"],
    ["template-faq-section", "FAQ cards", "faq", "faq-cards",
      "faq question questions answers help support"],
    ["section-help-intro", "Help centre introduction", "faq", "band",
      "help centre introduction faq tickets"],

    // ------------------------------------------------------------- contact
    ["template-contact-section", "Contact options", "contact", "features",
      "contact email message support form layout options"],
    ["section-contact-split", "Contact and support options", "contact",
      "contact-split",
      "contact support options reach us email ticket footer"],
    ["section-support-sla", "Support response times", "contact", "sla",
      "support response times sla reply tickets help"],
    ["section-help-topics", "Help topics", "contact", "topics",
      "help topics faq answers browse support"],
    ["section-before-contact", "Before contacting support", "contact",
      "checklist", "before contact checklist support ticket steps"],
    ["section-support-guide", "Better support requests", "contact",
      "steps", "better support requests tickets viewticket"],
    ["section-support-channels", "Support channels & SLA", "contact",
      "steps", "support channels sla tickets help faq live chat"],
    ["section-account-security", "Account security tips", "contact",
      "steps", "account security tips login signup resetpassword verify"],
    ["section-footer-mega", "Full footer", "contact", "footer",
      "footer full brand links legal bottom contact"],
    ["section-footer-help", "Footer support strip", "contact", "announcement",
      "footer support strip footer"],
    ["section-footer-links", "Multi-column footer", "contact", "footer-links",
      "multi-column footer links navigation legal bottom"],
    ["ticket-summary-card", "Support summary", "contact", "ticket",
      "support tickets help summary"],
    ["api-key-card", "API access", "contact", "api",
      "api key developer documentation guide access"],
    ["section-api-guide", "API getting started", "contact", "steps",
      "api getting started api developer"],
    ["section-api-examples", "API actions overview", "contact", "checklist",
      "api endpoints actions overview developer documentation integration"],

    // ----------------------------------------------------------- dashboard
    ["section-getting-started", "Getting started", "dashboard", "steps",
      "getting started dashboard first steps"],
    ["section-quick-actions", "Quick actions", "dashboard", "actions",
      "quick actions shortcuts dashboard orders funds support"],
    ["section-order-timeline", "Order timeline", "dashboard", "timeline",
      "order timeline steps tracking progress neworder"],
    ["section-order-format", "Mass order format", "dashboard", "format",
      "mass order format bulk example lines massorder"],
    ["section-order-guide", "Order checklist", "dashboard", "checklist",
      "order checklist neworder massorder"],
    ["section-order-status-guide", "Order status guide", "dashboard",
      "status",
      "order status guide orders completed-orders refill"],
    ["section-status-legend", "Order statuses", "dashboard", "status",
      "order statuses legend progress pending completed refill"],
    ["section-empty-orders", "Empty orders state", "dashboard", "empty",
      "empty orders no orders nothing yet start first order"],
    ["section-funds-guide", "Payment guidance", "dashboard", "split",
      "payment guidance addfunds transferfunds"],
    ["section-payment-methods", "Accepted payment methods", "dashboard",
      "features",
      "accepted payment methods cards crypto wallet addfunds"],
    ["section-payment-steps", "Payment steps", "dashboard", "payment",
      "payment steps add funds top up methods transferfunds kupon"],
    ["section-coupon-guide", "Redeem coupon steps", "dashboard", "steps",
      "redeem coupon promo code voucher bonus kupon"],
    ["section-subscription-guide", "Scheduled orders guide", "dashboard",
      "checklist",
      "scheduled orders guide subscriptions dripfeeds"],
    ["section-subscription-benefits", "Subscription benefits", "dashboard",
      "benefits",
      "subscription benefits recurring orders perks subscriptions dripfeeds"],
    ["section-how-it-works", "How ordering works", "dashboard", "steps",
      "how ordering works steps process guide dashboard neworder"],
    ["balance-widget", "Account balance", "dashboard", "metric",
      "account balance wallet funds money"],
    ["total-spent-card", "Total spending", "dashboard", "metric",
      "total spending spent money account"],
    ["active-orders-card", "Active orders", "dashboard", "metric",
      "active orders account status"],
    ["total-orders-card", "Total orders", "dashboard", "metric",
      "total orders account number"],
    ["recent-orders-table", "Recent orders", "dashboard", "table",
      "recent orders table account status"],
    ["full-dashboard-preset", "Dashboard layout", "dashboard", "dashboard",
      "dashboard account overview layout numbers orders"],

    // ------------------------------------------------------------- content
    ["section-article-grid", "Article grid", "content", "articles",
      "article grid blog news posts guides featured"],
    ["section-article-header", "Article header", "content", "article-header",
      "article header blog post title lead intro"],
    ["section-newsletter-cta", "Newsletter signup", "content", "newsletter",
      "newsletter signup subscribe email updates guides"],
    ["section-legal-toc", "Document contents", "content", "toc",
      "contents document terms index sections jump table"],
    ["template-blog-page", "Article layout", "content", "article",
      "article blog post news content"],
    ["section-news-intro", "News introduction", "content", "band",
      "news introduction blog updates"],
    ["section-article-callout", "Article callout", "content", "band",
      "article callout blog blogpost"],
    ["news-slider", "News highlights", "content", "news",
      "news updates announcements carousel slider"],
    ["section-terms-intro", "Terms introduction", "content", "steps",
      "terms introduction terms"],
    ["section-referral-share", "Referral invitation", "content", "referral",
      "referral invitation share link invite friends affiliate"],
    ["section-referral-guide", "Referral steps", "content", "steps",
      "referral steps affiliates"],
    ["referral-widget", "Referral widget", "content", "referral",
      "referral invitation affiliate share link widget"],

    // -------------------------------------------------------------- basics
    ["bld-section", "Section", "basics", "split", "section container layout"],
    ["row-container", "Row", "basics", "", "row columns container layout"],
    ["column-block", "Column", "basics", "", "column container layout"],
    ["smm-card", "Card", "basics", "", "card container benefit box"],
    ["smm-badge", "Badge", "basics", "", "badge pill label tag highlight"],
    ["smm-list", "Bullet list", "basics", "",
      "list bullets points checklist"],
    ["smm-quote", "Quote", "basics", "",
      "quote callout quotation highlight text"],
    ["smm-text", "Text", "basics", "", "text paragraph writing"],
    ["smm-heading", "Heading", "basics", "", "heading title headline"],
    ["smm-image", "Image", "basics", "", "image picture photo"],
    ["smm-button", "Button", "basics", "", "button action link"],
    ["smm-link", "Link", "basics", "", "link hyperlink"],
    ["divider", "Divider", "basics", "", "divider line separator"],
    ["spacer", "Space", "basics", "", "space spacer gap"],

    // ----------------------------------------------------------- developer
    ["section-api-quickstart", "API quick start", "developer", "code",
      "api quick start code sample developer integration steps"],
    ["section-api-endpoints", "API endpoint reference", "developer",
      "endpoints",
      "api endpoint endpoints reference developer actions request"],
    ["smm-custom-html", "Custom HTML", "developer", "",
      "custom html code developer"]
  ];

  var SYNONYMS = {
    price: ["pricing", "cost", "plans", "rates"],
    pricing: ["price", "cost", "plans", "rates"],
    cost: ["pricing", "price"],
    plan: ["pricing", "plans"],
    plans: ["pricing", "plan"],
    rate: ["rates", "pricing", "cost"],
    rates: ["rate", "pricing", "cost"],
    question: ["faq", "questions", "answers"],
    questions: ["faq", "question", "answers"],
    answer: ["faq", "answers"],
    answers: ["faq", "answer"],
    help: ["faq", "contact", "support", "ticket", "helpdesk"],
    support: ["contact", "ticket", "help", "whatsapp", "telegram"],
    contact: ["support", "ticket", "email", "form", "whatsapp", "telegram"],
    email: ["contact", "support", "newsletter"],
    ticket: ["support", "tickets", "contact"],
    tickets: ["ticket", "support", "contact"],
    number: ["stats", "numbers", "statistics", "metrics"],
    numbers: ["stats", "number", "statistics", "metrics"],
    stat: ["stats", "statistics"],
    stats: ["stat", "statistics", "numbers"],
    statistics: ["stats", "numbers", "metrics"],
    metrics: ["stats", "numbers", "statistics"],
    card: ["cards", "feature", "features"],
    cards: ["card", "feature", "features"],
    feature: ["features", "services"],
    features: ["feature", "services", "benefits"],
    service: ["services", "pricing"],
    services: ["service", "pricing", "catalogue"],
    hero: ["welcome", "banner", "headline", "spotlight"],
    welcome: ["hero", "banner", "intro", "overview", "dashboard", "account", "hello"],
    banner: ["hero", "announcement", "welcome", "promo"],
    announcement: ["banner", "promo", "alert", "update"],
    article: ["blog", "news", "post", "guide"],
    blog: ["article", "news", "post", "guides"],
    news: ["blog", "article", "updates"],
    post: ["article", "blog", "news"],
    api: ["developer", "key", "code", "endpoint", "endpoints", "integration"],
    balance: ["money", "funds", "wallet", "account"],
    order: ["orders", "recent", "account", "cart"],
    orders: ["order", "recent", "account", "cart"],
    referral: ["invite", "affiliate", "friends", "share", "commission"],
    affiliate: ["referral", "invite", "friends", "commission", "partners"],
    logo: ["image", "brand", "picture", "photo"],
    photo: ["image", "picture", "photo"],
    picture: ["image", "photo", "upload", "media"],
    cart: ["order", "orders", "services", "pricing"],
    buy: ["pricing", "services", "order"],
    login: ["auth", "account", "signin", "member"],
    signin: ["login", "auth", "signup"],
    signup: ["auth", "register", "join", "member"],
    register: ["signup", "auth", "account"],
    footer: ["bottom", "links", "copyright", "navigation", "legal"],
    header: ["top", "navigation", "nav", "promo", "strip"],
    social: ["icons", "links", "contact", "telegram", "whatsapp"],
    review: ["rating", "stars", "testimonials", "feedback", "proof"],
    reviews: ["review", "rating", "stars", "testimonials", "feedback"],
    rating: ["review", "stars", "testimonials", "feedback"],
    stars: ["review", "rating", "testimonials"],
    testimonials: ["review", "rating", "trust", "proof", "customers"],
    testimonial: ["review", "rating", "trust", "proof", "customer"],
    proof: ["review", "testimonials", "trust", "guarantee"],
    trust: ["reviews", "testimonials", "guarantee", "badges", "safe"],
    guarantee: ["trust", "refill", "safe"],
    guarantees: ["trust", "refill", "safe"],
    safe: ["trust", "secure", "security", "privacy"],
    secure: ["safe", "trust", "security"],
    security: ["safe", "trust", "privacy", "protect"],
    privacy: ["security", "trust", "safe"],
    code: ["api", "developer", "endpoint", "sample", "request"],
    developer: ["api", "code", "endpoints", "integration", "docs"],
    endpoint: ["api", "developer", "code", "request", "reference"],
    endpoints: ["endpoint", "api", "developer", "code", "reference"],
    integration: ["api", "developer", "code"],
    request: ["api", "endpoint", "code"],
    docs: ["documentation", "api", "guide", "developer"],
    documentation: ["docs", "api", "guide", "developer"],
    "404": ["error", "not found", "missing", "page"],
    error: ["404", "not found", "mistake", "missing"],
    missing: ["404", "error", "not found"],
    newsletter: ["email", "subscribe", "signup", "updates"],
    subscribe: ["newsletter", "email", "signup"],
    updates: ["news", "newsletter", "blog", "announcement"],
    contents: ["toc", "document", "index", "sections"],
    toc: ["contents", "document", "index", "sections", "terms"],
    index: ["contents", "toc", "document"],
    document: ["contents", "toc", "terms", "legal"],
    legal: ["terms", "privacy", "document", "footer"],
    terms: ["legal", "document", "policy", "contents"],
    compare: ["comparison", "versus", "plans", "child panel"],
    comparison: ["compare", "versus", "plans"],
    versus: ["compare", "comparison"],
    tier: ["tiers", "commission", "affiliate", "referral", "rank"],
    tiers: ["tier", "commission", "affiliate", "referral"],
    commission: ["affiliate", "tier", "referral", "earnings"],
    earnings: ["commission", "affiliate", "referral"],
    partners: ["affiliate", "reseller", "referral"],
    reseller: ["affiliate", "child panel", "wholesale", "agency"],
    wholesale: ["reseller", "agency", "child panel"],
    agency: ["reseller", "wholesale", "affiliate"],
    panel: ["child panel", "reseller", "dashboard"],
    timeline: ["steps", "tracking", "progress", "status", "process"],
    status: ["orders", "progress", "tracking", "legend", "timeline"],
    legend: ["status", "guide", "legend"],
    progress: ["status", "tracking", "timeline"],
    tracking: ["order", "status", "track", "progress"],
    track: ["tracking", "orders", "status"],
    format: ["example", "mass", "bulk", "lines"],
    mass: ["format", "bulk", "multiple", "massorder"],
    bulk: ["mass", "format", "multiple"],
    payment: ["pay", "gateway", "crypto", "wallet", "balance", "fund", "top up"],
    payments: ["payment", "methods", "gateway", "wallet"],
    pay: ["payment", "payments", "gateway"],
    wallet: ["balance", "payment", "crypto"],
    crypto: ["payment", "wallet", "bitcoin"],
    fund: ["funds", "addfunds", "balance", "payment"],
    funds: ["fund", "balance", "addfunds", "payment"],
    steps: ["step", "guide", "timeline", "process", "how"],
    step: ["steps", "guide", "process"],
    process: ["steps", "how", "guide", "timeline"],
    guide: ["steps", "how", "tutorial", "documentation"],
    how: ["guide", "steps", "process"],
    tutorial: ["guide", "steps", "how"],
    benefits: ["perks", "advantages", "features", "why"],
    perk: ["benefits", "rewards"],
    perks: ["benefits", "rewards"],
    rewards: ["bonus", "referral", "affiliate", "benefits"],
    bonus: ["promo", "discount", "reward", "offer"],
    promo: ["promotion", "discount", "bonus", "offer"],
    promotion: ["promo", "discount", "offer"],
    discount: ["promo", "offer", "bonus"],
    offer: ["promo", "discount", "bonus"],
    coupon: ["promo", "voucher", "discount", "kupon"],
    coupons: ["coupon", "promo", "voucher", "kupon"],
    voucher: ["coupon", "promo", "bonus"],
    empty: ["nothing", "blank", "no orders", "start"],
    quick: ["actions", "shortcuts", "fast"],
    actions: ["quick", "shortcuts", "buttons"],
    action: ["actions", "button"],
    overview: ["dashboard", "welcome", "summary"],
    subscription: ["subscriptions", "recurring", "scheduled"],
    subscriptions: ["subscription", "recurring", "scheduled"],
    recurring: ["subscription", "scheduled"],
    scheduled: ["subscription", "timeline", "plan"],
    sla: ["response", "reply", "support", "times"],
    reply: ["sla", "response", "support"],
    response: ["sla", "reply", "support"],
    topic: ["topics", "help", "faq"],
    topics: ["topic", "help", "faq"],
    shortcuts: ["quick actions", "actions", "dashboard"],
    faq: ["question", "answers", "help"],
    counter: ["numbers", "statistics"],
    packages: ["pricing", "plans"],
    plugins: ["api", "developer"],
    image: ["picture", "photo"],
    divider: ["line", "separator"],
    separator: ["divider", "line"],
    spacer: ["space", "gap"],
    gap: ["space", "spacer"],
    button: ["cta", "action", "link"],
    cta: ["button", "call to action", "action"],
    heading: ["title", "headline"],
    title: ["heading", "headline"],
    headline: ["heading", "title"],
    paragraph: ["text", "copy"],
    text: ["paragraph", "copy", "writing"],
    quote: ["quotation", "callout"],
    quotation: ["quote", "callout"],
    badge: ["label", "tag", "pill"],
    tag: ["badge", "label"],
    list: ["bullet", "points", "checklist"],
    bullet: ["list", "points"],
    layout: ["section", "row", "column", "grid"],
    grid: ["columns", "cards", "layout"],
    column: ["columns", "row", "layout"],
    columns: ["column", "row", "layout"],
    row: ["columns", "layout"],
    section: ["container", "layout", "block"]
  };

  var PURPOSES = {
    // Hero
    "hero-section": "Introduce your business with a headline and button.",
    "section-hero-spotlight": "Open a page with a bold headline, two actions and a product preview.",
    "template-dashboard-hero": "Welcome customers and show account information.",
    "announcement-banner": "Highlight an update or promotion.",
    "section-account-help": "Welcome returning customers beside the login form.",
    "section-signup-intro": "Introduce the benefits of creating an account.",
    "section-header-promo": "Display a compact promotional announcement strip at the top.",
    "section-error-hero": "Turn a missing page into a friendly route back to the shop.",
    "section-cta-band": "Close a page with one bright action band and a clear next step.",
    "section-welcome-panel": "Greet signed-in customers with quick actions and account numbers.",
    "section-bonus-banner": "Promote a top-up bonus with one clear call to action.",

    // Proof
    "section-testimonials": "Let happy customers recommend your service with star reviews.",
    "section-trust-badges": "Reassure visitors with four short trust and safety badges.",

    // Services
    "feature-cards-row": "Explain three benefits of your service.",
    "section-bento-features": "Show one standout benefit beside three supporting feature cards.",
    "template-pricing-table": "Present three pricing options side by side.",
    "section-pricing-plans": "Compare three clear plans with a highlighted popular option.",
    "services-preview": "Give customers a quick look at your services.",
    "template-services-grid": "Introduce service categories in a card grid.",
    "section-media-checklist": "Pair a product preview with three benefits and one action.",
    "section-affiliate-tiers": "Show three commission tiers so partners know what they earn.",
    "section-reseller-compare": "Compare child panel options side by side in four clear rows.",
    "section-service-benefits": "Help customers compare services before ordering.",
    "section-platform-showcase": "Showcase major social networks and services you support.",
    "section-reseller-benefits": "Present wholesale advantages for agencies and resellers.",
    "section-reseller-guide": "Explain what to prepare for a child panel.",

    // Stats
    "stats-banner": "Highlight important numbers in one row.",
    "template-stats-banner": "Present key numbers in separate cards.",
    "section-stats-ribbon": "Sum up four results in one tidy horizontal ribbon.",
    "stats-row-preset": "Show account numbers together.",
    "section-account-highlights": "Show four account highlights with a simple follow-up action.",

    // FAQ
    "faq-accordion": "Help customers find answers to common questions.",
    "section-faq-split": "Answer the most common questions in an easy two-column layout.",
    "template-faq-section": "Present questions and answers as cards.",
    "section-help-intro": "Introduce the main topics in your help centre.",

    // Contact
    "template-contact-section": "Offer the quickest ways for customers to reach support.",
    "section-contact-split": "Show the ways to reach support beside a helpful preview.",
    "section-support-sla": "Set expectations with expected reply times for support.",
    "section-help-topics": "Group help links into four easy-to-scan topic cards.",
    "section-before-contact": "Help customers solve small issues before opening a ticket.",
    "section-support-guide": "Help customers write a useful support request.",
    "section-support-channels": "Show customers how to reach support and expected response times.",
    "section-account-security": "Offer simple guidance for protecting account access.",
    "section-footer-mega": "Finish every page with a full footer, links and legal line.",
    "section-footer-help": "Add a helpful support link to your footer.",
    "section-footer-links": "Organize helpful navigation and policy links in the footer.",
    "ticket-summary-card": "Show a summary of support activity.",
    "api-key-card": "Present account API access information.",
    "section-api-guide": "Explain the first steps of a secure API integration.",
    "section-api-examples": "Provide a clear overview of standard API actions for developers.",

    // Dashboard
    "section-getting-started": "Begin with a simple three-step account guide.",
    "section-quick-actions": "Give customers four shortcuts to the pages they use most.",
    "section-order-timeline": "Walk customers through an order in four simple steps.",
    "section-order-format": "Show the exact format for a mass order with example lines.",
    "section-order-guide": "Help customers prepare an order before using the form.",
    "section-order-status-guide": "Explain progress and where to get order help.",
    "section-status-legend": "Explain each order status so customers know what to expect.",
    "section-empty-orders": "Turn an empty orders page into a friendly prompt to start.",
    "section-funds-guide": "Guide customers through the existing payment options.",
    "section-payment-methods": "Highlight accepted payment options and instant top-ups.",
    "section-payment-steps": "Guide customers through adding funds in three easy steps.",
    "section-coupon-guide": "Explain how to redeem promotional codes and bonus vouchers.",
    "section-subscription-guide": "Introduce recurring orders and scheduling.",
    "section-subscription-benefits": "Explain the perks of recurring orders with a friendly aside.",
    "section-how-it-works": "Walk customers through ordering in three clear steps.",
    "balance-widget": "Show the customer's account balance.",
    "total-spent-card": "Show the customer's total spending.",
    "active-orders-card": "Show the customer's active order count.",
    "total-orders-card": "Show the customer's total order count.",
    "recent-orders-table": "Present recent orders in a table.",
    "full-dashboard-preset": "Add an account overview with several sections.",

    // Content
    "section-article-grid": "Feature your newest articles in a scannable card grid.",
    "section-article-header": "Start an article with a large title, meta line and lead paragraph.",
    "section-newsletter-cta": "Invite readers to subscribe for updates and new guides.",
    "section-legal-toc": "Help readers jump to each part of a long document.",
    "template-blog-page": "Start an article with a headline and content layout.",
    "section-news-intro": "Give your published articles a clear introduction.",
    "section-article-callout": "Finish an article with a useful next step.",
    "news-slider": "Highlight news and updates.",
    "section-terms-intro": "Introduce the terms customers should read.",
    "section-referral-share": "Invite customers to share their referral link.",
    "section-referral-guide": "Explain how to use the existing referral tools.",
    "referral-widget": "Help customers share their referral invitation.",

    // Basics
    "bld-section": "Add a full-width section shell with a heading and a place for content.",
    "row-container": "Place two columns side by side to build a simple layout.",
    "column-block": "Add one padded column that accepts any element.",
    "smm-card": "Frame a heading and paragraph in a polished card.",
    "smm-badge": "Add a compact label or highlight.",
    "smm-list": "Make a short list easy to scan.",
    "smm-quote": "Draw attention to one important idea.",
    "smm-text": "Add a readable paragraph of text.",
    "smm-heading": "Add a large display heading.",
    "smm-image": "Add a picture with rounded corners and a soft shadow.",
    "smm-button": "Add a primary action button.",
    "smm-link": "Add a simple arrow link.",
    "divider": "Separate two parts of the page with a thin line.",
    "spacer": "Add a little empty space between elements.",

    // Developer
    "section-api-quickstart": "Get developers started with three steps and a code sample.",
    "section-api-endpoints": "List the main API actions in one clear reference table.",
    "smm-custom-html": "Paste your own HTML when a native element is not enough."
  };

  // Ready-made sections are complete, self-contained starting points.
  // Wizards and tests query this metadata independently of category labels.
  var readyMadeIds = new Set([
    "section-hero-spotlight",
    "section-bento-features",
    "section-testimonials",
    "section-pricing-plans",
    "section-cta-band",
    "section-faq-split",
    "section-article-grid",
    "section-article-header",
    "section-newsletter-cta",
    "section-legal-toc",
    "section-footer-mega",
    "section-error-hero",
    "section-contact-split",
    "section-media-checklist",
    "section-stats-ribbon",
    "section-trust-badges",
    "section-welcome-panel",
    "section-quick-actions",
    "section-order-timeline",
    "section-order-format",
    "section-status-legend",
    "section-payment-steps",
    "section-bonus-banner",
    "section-support-sla",
    "section-before-contact",
    "section-help-topics",
    "section-api-quickstart",
    "section-api-endpoints",
    "section-affiliate-tiers",
    "section-referral-share",
    "section-subscription-benefits",
    "section-reseller-compare",
    "section-empty-orders",
    "section-account-highlights",

    "section-getting-started",
    "section-order-guide",
    "section-order-status-guide",
    "section-funds-guide",
    "section-support-guide",
    "section-account-help",
    "section-signup-intro",
    "section-account-security",
    "section-api-guide",
    "section-referral-guide",
    "section-service-benefits",
    "section-help-intro",
    "section-terms-intro",
    "section-news-intro",
    "section-article-callout",
    "section-subscription-guide",
    "section-reseller-guide",
    "section-footer-help",
    "section-platform-showcase",
    "section-how-it-works",
    "section-trust-guarantees",
    "section-payment-methods",
    "section-reseller-benefits",
    "section-support-channels",
    "section-api-examples",
    "section-coupon-guide",
    "section-header-promo",
    "section-footer-links",

    "full-dashboard-preset", "template-dashboard-hero", "template-services-grid",
    "template-faq-section", "template-pricing-table", "template-contact-section",
    "template-stats-banner", "template-blog-page"
  ]);

  function isReadyMade(blockId) {
    return readyMadeIds.has(blockId);
  }

  function detailsById(blockId) {
    var entry = entryById(blockId);
    if (!entry) return null;

    return {
      id: entry[0],
      label: entry[1],
      purpose: PURPOSES[blockId] ||
        "Add an individual element to your page.",
      previewKind: entry[3],
      readyMade: isReadyMade(entry[0]),
      note: blockId === "template-pricing-table"
        ? "Example prices. Edit the offers and links before publishing."
        : blockId.indexOf("section-") === 0
        ? "Editable guidance. Review the wording to match your panel before publishing."
        : blockId === "template-contact-section"
        ? "This adds contact options. It does not connect a new message service."
        : "Layout illustration. Colours and displayed data may differ."
    };
  }
  function groupById(id) {
    return GROUPS.find(function (group) {
      return group.id === id;
    });
  }

  function entryById(id) {
    return ENTRIES.find(function (entry) {
      return entry[0] === id;
    });
  }

  function isSection(entry) {
    if (!entry) return false;
    if (entry[2] === "basics") return false;
    // The developer group holds both the custom HTML element and the API
    // ready-made sections, so only section-prefixed ids count as sections.
    if (entry[2] === "developer") return entry[0].indexOf("section-") === 0;
    return true;
  }

  function escapeXml(value) {
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function previewSvg(kind) {
    var markup = "";
    var accent = "#e8a93b";
    var accentSoft = "#3b3222";
    var panel = "#1b2130";
    var panelBorder = "#2c354d";
    var muted = "#7c8499";
    var foreground = "#e7ecf5";
    var ink = "#141925";

    function rect(x, y, width, height, fill, radius, stroke) {
      markup += '<rect x="' + x + '" y="' + y +
        '" width="' + width + '" height="' + height +
        '" rx="' + (radius === undefined ? 4 : radius) +
        '" fill="' + fill + '"' +
        (stroke ? ' stroke="' + stroke + '" stroke-width="1"' : "") + "/>";
    }

    function text(x, y, value, size, fill, anchor) {
      markup += '<text x="' + x + '" y="' + y +
        '" fill="' + (fill || foreground) +
        '" font-size="' + size +
        '" font-weight="600" font-family="Arial,sans-serif"' +
        (anchor ? ' text-anchor="' + anchor + '"' : "") + ">" +
        escapeXml(value) + "</text>";
    }

    function pill(x, y, width, label) {
      rect(x, y, width, 13, accentSoft, 6, accent);
      if (label) {
        text(x + 7, y + 9.5, label, 7.5, accent);
      }
    }

    // Eyebrow pill sized to its label, used by the newer thumbnails.
    function labelPill(x, y, label) {
      var width = Math.round(String(label).length * 5.1 + 14);
      rect(x, y, width, 14, accentSoft, 7, accent);
      text(x + 7, y + 10, label, 7.2, accent);
      return width;
    }

    function lines(x, y, width, count) {
      for (var index = 0; index < count; index += 1) {
        rect(x, y + index * 10,
          width - (index === count - 1 ? width * 0.22 : 0),
          3, muted, 1.5);
      }
    }

    function button(x, y, width, height) {
      var boxHeight = height || 16;
      rect(x, y, width, boxHeight, accent, 5);
      rect(x + 9, y + boxHeight / 2 - 1, width - 18, 2, ink, 1);
    }

    function ghostButton(x, y, width, height) {
      var boxHeight = height || 16;
      rect(x, y, width, boxHeight, panel, 5, panelBorder);
      rect(x + 9, y + boxHeight / 2 - 1, width - 18, 2, muted, 1);
    }

    function chip(x, y, label) {
      var width = Math.round(String(label).length * 4.7 + 14);
      rect(x, y, width, 14, panel, 7, panelBorder);
      text(x + 7, y + 10, label, 7, foreground);
    }

    // Small accent / outline square with a text glyph inside.
    function softBox(x, y, size, glyph) {
      rect(x, y, size, size, accentSoft,
        Math.max(4, Math.round(size * 0.24)), accent);
      if (glyph) {
        text(x + size / 2, y + size / 2 + size * 0.16, glyph,
          Math.max(6.5, size * 0.33), accent, "middle");
      }
    }

    function stars(x, y) {
      for (var index = 0; index < 5; index += 1) {
        rect(x + index * 10, y, 6, 6, accent, 2);
      }
    }

    function bars(x, y, width, height) {
      var values = [0.4, 0.62, 0.48, 0.8, 0.62, 1];
      var gap = 5;
      var barWidth = (width - gap * (values.length - 1)) / values.length;
      for (var index = 0; index < values.length; index += 1) {
        var barHeight = Math.max(5, height * values[index]);
        rect(x + index * (barWidth + gap), y + height - barHeight,
          barWidth, barHeight,
          index >= values.length - 2 ? accent : "#2a3550", 2);
      }
    }

    function codeBlock(x, y, width, height) {
      rect(x, y, width, height, ink, 8, panelBorder);
      rect(x + 10, y + 10, width - 20, 5, "#232a3c", 2.5);
      for (var line = 0; line < 6; line += 1) {
        rect(x + 12, y + 24 + line * 12,
          width - 24 - (line % 3) * 16, 3,
          line === 1 ? accent : muted, 1.5);
      }
    }

    function miniMockup(x, y, width, height) {
      rect(x, y, width, height, ink, 9, panelBorder);
      rect(x + 10, y + 10, width - 20, 5, "#232a3c", 2.5);
      rect(x + 10, y + 21, width - 20, 32, panel, 5, panelBorder);
      text(x + 18, y + 42, "$842.10", 12.5, accent);
      rect(x + 10, y + 59, width - 20, 16, panel, 4, panelBorder);
      rect(x + 16, y + 65, width * 0.45, 3, muted, 1.5);
      bars(x + 10, y + height - 42, width - 20, 30);
    }

    function checkLine(x, y, width) {
      rect(x, y, 15, 15, accent, 5);
      text(x + 7.5, y + 11, "\u2713", 9, ink, "middle");
      rect(x + 22, y + 6, width, 3, muted, 1.5);
    }

    function avatarRow(x, y) {
      rect(x, y, 20, 20, accentSoft, 6, accent);
      text(x + 10, y + 14, "AJ", 7.5, accent, "middle");
      rect(x + 27, y + 5, 60, 3, foreground, 1.5);
      rect(x + 27, y + 12, 42, 2.5, muted, 1.2);
    }

    function quoteCardMini(x, y, width, height) {
      rect(x, y, width, height, panel, 7, panelBorder);
      stars(x + 8, y + 8);
      rect(x + 8, y + 20, width - 16, 3, muted, 1.5);
      rect(x + 8, y + 27, width - 26, 3, muted, 1.5);
      avatarRow(x + 8, y + height - 28);
    }

    function trustBadge(x, y, width, height) {
      rect(x, y, width, height, panel, 6, panelBorder);
      rect(x + 9, y + 9, 16, 16, accentSoft, 5, accent);
      text(x + 17, y + 21, "\u2713", 9, accent, "middle");
      rect(x + 32, y + 12, width * 0.45, 3, foreground, 1.5);
      rect(x + 9, y + 33, width - 22, 2.5, muted, 1.2);
    }

    function featureMini(x, y, width, height, glyph) {
      rect(x, y, width, height, panel, 7, panelBorder);
      softBox(x + 9, y + 9, 17, glyph);
      rect(x + 9, y + 33, width - 26, 3, foreground, 1.5);
      rect(x + 9, y + 40, width - 36, 2.5, muted, 1.2);
    }

    function faqRowMini(x, y, width, height) {
      rect(x, y, width, height, panel, 6, panelBorder);
      rect(x + 9, y + 10, 6, 6, accent, 3);
      rect(x + 21, y + 11.5, width - 34, 3, foreground, 1.5);
      rect(x + 21, y + 20, width - 52, 2.5, muted, 1.2);
    }

    function footerColumn(x, y, width) {
      rect(x, y, width * 0.5, 3, foreground, 1.5);
      for (var index = 0; index < 3; index += 1) {
        rect(x, y + 12 + index * 9,
          width * (0.82 - index * 0.12), 2.5, muted, 1.2);
      }
    }

    function contactOption(x, y, width) {
      rect(x, y, width, 34, panel, 6, panelBorder);
      softBox(x + 8, y + 8, 18, "\u2726");
      rect(x + 33, y + 11, width - 50, 3, foreground, 1.5);
      rect(x + 33, y + 19, width - 66, 2.5, muted, 1.2);
    }

    function slaCard(x, y, width, height, meta) {
      rect(x, y, width, height, panel, 7, panelBorder);
      softBox(x + 9, y + 9, 20, "\u2726");
      text(x + width - 9, y + 23, meta, 7, accent, "end");
      rect(x + 9, y + 38, width - 20, 3, foreground, 1.5);
      rect(x + 9, y + 46, width - 30, 2.5, muted, 1.2);
      rect(x + 9, y + 54, width - 40, 2.5, muted, 1.2);
      rect(x + 9, y + height - 24, width - 30, 3, accent, 1.5);
    }

    function topicTile(x, y, width, height) {
      rect(x, y, width, height, panel, 7, panelBorder);
      softBox(x + 9, y + 9, 18, "\u2726");
      rect(x + 9, y + 34, width - 26, 3, foreground, 1.5);
      rect(x + 9, y + 41, width - 40, 2.5, muted, 1.2);
    }

    function actionTile(x, y, width, height, glyph) {
      rect(x, y, width, height, panel, 7, panelBorder);
      softBox(x + 9, y + 9, 19, glyph);
      rect(x + 9, y + 36, width - 24, 3, foreground, 1.5);
      rect(x + 9, y + 43, width - 40, 2.5, muted, 1.2);
    }

    function timelineStep(x, y, index, width) {
      if (index < 3) {
        rect(x + 10, y + 22, 1, 10, panelBorder, 0.5);
      }
      rect(x, y, 22, 22, index === 0 ? accent : accentSoft, 7, accent);
      text(x + 11, y + 15, "0" + (index + 1), 8,
        index === 0 ? ink : accent, "middle");
      rect(x + 31, y + 4, width, 3, foreground, 1.5);
      rect(x + 31, y + 12, width * 0.72, 2.5, muted, 1.2);
    }

    function formatLine(x, y, width, primary) {
      rect(x, y, 5, 5, primary ? accent : muted, 2.5);
      rect(x + 11, y + 1.5, width, 2.5,
        primary ? accent : muted, 1.2);
    }

    function statusTile(x, y, width, height, highlighted) {
      rect(x, y, width, height, panel, 6,
        highlighted ? accent : panelBorder);
      rect(x + 10, y + 11, 7, 7, highlighted ? accent : muted, 3.5);
      rect(x + 23, y + 12, width * 0.4, 3, foreground, 1.5);
      rect(x + 10, y + 27, width - 24, 2.5, muted, 1.2);
      rect(x + 10, y + 35, width - 44, 2.5, muted, 1.2);
    }

    function numberedRow(x, y, width) {
      rect(x, y, width, 26, panel, 6, panelBorder);
      rect(x + 6, y + 6, 14, 14, accentSoft, 4, accent);
      rect(x + 25, y + 8, width - 40, 3, foreground, 1.5);
      rect(x + 25, y + 16, width - 56, 2.5, muted, 1.2);
    }

    function methodRow(x, y, width, glyph) {
      rect(x, y, width, 18, ink, 5, panelBorder);
      rect(x + 6, y + 5, 8, 8, accentSoft, 3);
      text(x + 10, y + 12, glyph, 6, accent, "middle");
      rect(x + 20, y + 7, width - 34, 3, muted, 1.5);
    }

    function benefitRow(x, y, width, lineWidth) {
      rect(x, y, 16, 16, accentSoft, 5, accent);
      text(x + 8, y + 12, "\u2713", 9, accent, "middle");
      rect(x + 24, y + 2, width, 3, foreground, 1.5);
      rect(x + 24, y + 10, lineWidth, 2.5, muted, 1.2);
    }

    function articleMini(x, y, width, height) {
      rect(x, y, width, height, panel, 7, panelBorder);
      rect(x + 8, y + 8, width - 16, 22, "#232a3c", 5);
      rect(x + 8, y + 38, width - 22, 3, foreground, 1.5);
      rect(x + 8, y + 45, width - 38, 2.5, muted, 1.2);
      rect(x + 8, y + 54, width * 0.4, 2.5, muted, 1.2);
    }

    function tocRow(x, y, width, index) {
      rect(x, y, width, 24, panel, 5, panelBorder);
      text(x + 8, y + 16, "0" + (index + 1), 8, accent);
      rect(x + 30, y + 10, width - 44, 3, muted, 1.5);
    }

    function endpointRow(x, y, width, method) {
      rect(x, y, width, 24, panel, 5, panelBorder);
      rect(x + 6, y + 7, 34, 10, "#232a3c", 3);
      text(x + 23, y + 15, method, 7, accent, "middle");
      rect(x + 47, y + 6, width - 60, 3, foreground, 1.5);
      rect(x + 47, y + 13, width - 90, 2.5, muted, 1.2);
    }

    function tierColumn(x, y, width, height, index, value, featured) {
      rect(x, y, width, height,
        featured ? "#2a261d" : panel, 8,
        featured ? accent : panelBorder);
      rect(x + 9, y + 9, 16, 16,
        featured ? accent : "#28324a", 5);
      text(x + 17, y + 21, index, 8,
        featured ? ink : accent, "middle");
      text(x + 9, y + 48, value, 15,
        featured ? accent : foreground);
      rect(x + 9, y + 56, width - 26, 2.5, muted, 1.2);
      rect(x + 9, y + 70, width - 18, 30, ink, 5, panelBorder);
      rect(x + 14, y + 77, width * 0.34, 2.5, muted, 1.2);
      rect(x + 14, y + 84, width * 0.48, 3,
        featured ? accent : foreground, 1.5);
      if (featured) {
        button(x + 9, y + height - 26, width - 18, 16);
      }
    }

    function compareRow(x, y, width) {
      rect(x, y, width, 22, panel, 5, panelBorder);
      rect(x + 9, y + 9, width * 0.3, 3, foreground, 1.5);
      rect(x + width * 0.52, y + 9, 7, 3, accent, 1.5);
      rect(x + width * 0.74, y + 9, 7, 3, accent, 1.5);
    }

    function metricTile(x, y, width, height, value) {
      rect(x, y, width, height, panel, 6, panelBorder);
      text(x + 9, y + 19, value, 12, accent);
      rect(x + 9, y + 27, width * 0.5, 2.5, muted, 1.2);
    }

    function authRow(x, y, width) {
      rect(x, y, 16, 16, accentSoft, 5, accent);
      text(x + 8, y + 12, "\u2713", 9, accent, "middle");
      rect(x + 25, y + 2, width, 3, foreground, 1.5);
      rect(x + 25, y + 11, width - 28, 2.5, muted, 1.2);
    }

    function platformChip(x, y, glyph) {
      rect(x, y, 90, 32, panel, 6, panelBorder);
      softBox(x + 7, y + 7, 18, glyph);
      rect(x + 31, y + 10, 44, 3, foreground, 1.5);
      rect(x + 31, y + 18, 34, 2.5, muted, 1.2);
    }

    function checkCell(x, y, width, height) {
      rect(x, y, width, height, panel, 6, panelBorder);
      rect(x + 8, y + 8, 14, 14, accent, 5);
      text(x + 15, y + 19, "\u2713", 8, ink, "middle");
      rect(x + 28, y + 10, width - 38, 3, foreground, 1.5);
      rect(x + 8, y + 29, width - 18, 2.5, muted, 1.2);
      rect(x + 8, y + 37, width - 34, 2.5, muted, 1.2);
    }

    function cards(count, pricing) {
      var gap = 10;
      var width = (288 - gap * (count - 1)) / count;

      for (var index = 0; index < count; index += 1) {
        var x = 16 + index * (width + gap);
        var isFeatured = pricing && index === 1;
        rect(x, 42, width, 120,
          isFeatured ? "#2a261d" : panel, 7,
          isFeatured ? accent : panelBorder);
        rect(x + 10, 54, 18, 18, isFeatured ? accent : "#28324a", 5);
        text(x + 15, 66, String(index + 1), 9, isFeatured ? ink : accent);
        text(x + 10, 88,
          pricing ? ["$10", "$30", "$60"][index] : ["Clear", "Track", "Help"][index],
          pricing ? 14 : 10.5);
        lines(x + 10, 100, width - 20, 3);
        if (pricing) button(x + 10, 140, width - 20);
      }
    }

    function statsCards() {
      for (var index = 0; index < 4; index += 1) {
        var x = 16 + index * 74;
        rect(x, 56, 66, 70, panel, 6, panelBorder);
        rect(x + 9, 66, 22, 3, muted, 1);
        text(x + 9, 92, ["50K+", "500+", "99%", "24/7"][index],
          13, accent);
        rect(x + 9, 105, 46, 3, muted, 1);
      }
    }

    rect(0, 0, 320, 180, "#0d1119", 8);

    switch (kind) {
      case "checklist":
        pill(16, 10, 56, "GUIDE");
        text(80, 20, "A quick checklist", 13);
        for (var check = 0; check < 3; check += 1) {
          var checkY = 34 + check * 44;
          rect(16, checkY, 288, 36, panel, 7, panelBorder);
          rect(26, checkY + 9, 18, 18, accent, 9);
          text(32, checkY + 22, String(check + 1), 10, ink);
          lines(54, checkY + 12, 224, 2);
        }
        break;
      case "steps":
        pill(16, 12, 54, "STEPS");
        text(78, 22, "Your next steps", 13);
        for (var step = 0; step < 3; step += 1) {
          var stepX = 16 + step * 99;
          rect(stepX, 40, 90, 122, panel, 9, panelBorder);
          rect(stepX + 10, 52, 24, 24, accent, 7);
          text(stepX + 16, 68, "0" + (step + 1), 10, ink);
          lines(stepX + 10, 92, 68, 4);
        }
        break;
      case "split":
        pill(18, 16, 64, "OVERVIEW");
        text(18, 44, "Welcome back", 16);
        lines(18, 56, 224, 2);
        rect(18, 92, 137, 68, panel, 9, panelBorder);
        rect(165, 92, 137, 68, panel, 9, panelBorder);
        rect(30, 104, 28, 4, accent, 2);
        rect(177, 104, 28, 4, accent, 2);
        lines(30, 118, 110, 3);
        lines(177, 118, 110, 3);
        break;
      case "hero":
        rect(0, 0, 320, 180, "#0d1119", 8);
        rect(14, 14, 292, 152, "#151b28", 10, "#3a3320");
        pill(122, 28, 76, "WELCOME");
        text(48, 66, "Grow your social presence", 16);
        lines(66, 82, 188, 2);
        button(115, 118, 90);
        break;

      case "hero-stats":
        text(18, 28, "Welcome to your dashboard", 14);
        lines(18, 38, 190, 1);
        statsCards();
        button(18, 142, 86);
        break;

      case "announcement":
        rect(16, 36, 288, 106, "#2a2419", 9, accent);
        rect(28, 52, 20, 20, accent, 10);
        text(35, 66, "!", 12, ink);
        text(58, 66, "Latest announcement", 14);
        lines(58, 82, 210, 2);
        button(58, 112, 88);
        break;

      case "features":
        pill(16, 13, 66, "BENEFITS");
        text(90, 23, "Why choose us", 13);
        cards(3, false);
        break;

      case "pricing":
        pill(16, 13, 56, "PLANS");
        text(80, 23, "Choose your plan", 13);
        cards(3, true);
        break;

      case "services-grid":
        pill(16, 13, 66, "PLATFORMS");
        text(90, 23, "Our services", 13);
        for (var cell = 0; cell < 6; cell += 1) {
          var column = cell % 3;
          var row = Math.floor(cell / 3);
          var left = 16 + column * 99;
          var top = 40 + row * 63;
          rect(left, top, 90, 54, panel, 7, panelBorder);
          rect(left + 9, top + 9, 16, 16, accent, 5);
          lines(left + 9, top + 33, 66, 2);
        }
        break;

      case "services-list":
      case "table":
        text(16, 26,
          kind === "table" ? "Recent orders" : "Our services", 13);
        rect(16, 40, 288, 20, "#232a3c", 4, panelBorder);
        for (var rowIndex = 0; rowIndex < 4; rowIndex += 1) {
          var rowY = 66 + rowIndex * 24;
          rect(16, rowY, 288, 20, panel, 4, panelBorder);
          rect(27, rowY + 8, 122, 3, muted, 1);
          rect(169, rowY + 8, 49, 3, muted, 1);
          rect(253, rowY + 5, 36, 10, accent, 5);
        }
        break;

      case "stats":
        rect(16, 38, 288, 102, panel, 9, panelBorder);
        for (var statIndex = 0; statIndex < 4; statIndex += 1) {
          var statX = 28 + statIndex * 69;
          rect(statX - 4, 52, 62, 74, ink, 6, panelBorder);
          text(statX + 4, 86,
            ["50K+", "500+", "99%", "24/7"][statIndex], 14, accent);
          rect(statX + 4, 102, 42, 3, muted, 1);
        }
        break;

      case "stats-cards":
        pill(16, 15, 62, "METRICS");
        text(86, 25, "At a glance", 13);
        statsCards();
        break;

      case "faq":
      case "faq-cards":
        pill(16, 13, 44, "FAQ");
        text(68, 23, "Questions & answers", 13);
        for (var faqIndex = 0; faqIndex < 4; faqIndex += 1) {
          var faqY = 40 + faqIndex * 31;
          rect(16, faqY, 288, 25, panel, 5, kind === "faq-cards" ? panelBorder : undefined);
          rect(28, faqY + 9, 7, 7, accent, 3);
          rect(45, faqY + 11, 208 - faqIndex * 13, 3, muted, 1);
        }
        break;

      case "contact":
        rect(48, 12, 224, 156, panel, 9, panelBorder);
        text(68, 36, "Contact us", 13);
        for (var field = 0; field < 3; field += 1) {
          var fieldY = 49 + field * 28;
          rect(68, fieldY, 184, 20, ink, 4, panelBorder);
          rect(78, fieldY + 9, 69, 2, muted, 1);
        }
        button(68, 138, 184);
        break;

      case "metric":
        rect(39, 30, 242, 118, panel, 9, panelBorder);
        rect(57, 48, 22, 22, accent, 6);
        text(64, 63, "$", 12, ink);
        text(57, 104, "842.10", 28);
        lines(57, 121, 125, 1);
        break;

      case "ticket":
        rect(32, 22, 256, 136, panel, 9, panelBorder);
        text(49, 46, "Support tickets", 14);
        lines(49, 64, 173, 2);
        rect(49, 94, 68, 22, accentSoft, 5, accent);
        text(60, 109, "2 Open", 9.5, accent);
        button(49, 128, 116);
        break;

      case "api":
        rect(32, 22, 256, 136, panel, 9, panelBorder);
        text(49, 48, "API access", 14);
        rect(49, 68, 221, 30, "#0d1119", 5, panelBorder);
        text(59, 87, "sk-•••• •••• ••••", 11, muted);
        button(49, 116, 103);
        break;

      case "dashboard":
        for (var dashboardIndex = 0;
          dashboardIndex < 4; dashboardIndex += 1) {
          var dashboardX = 16 + dashboardIndex * 74;
          rect(dashboardX, 16, 66, 46, panel, 5, panelBorder);
          rect(dashboardX + 8, 24, 11, 11, accent, 3);
          rect(dashboardX + 8, 45, 43, 4, foreground, 1);
        }
        rect(16, 74, 190, 90, panel, 6, panelBorder);
        lines(28, 90, 155, 6);
        rect(216, 74, 88, 90, panel, 6, panelBorder);
        lines(228, 90, 59, 6);
        break;

      case "news":
        rect(16, 20, 288, 136, panel, 9, panelBorder);
        rect(28, 32, 112, 112, "#232a3c", 6, panelBorder);
        rect(28, 32, 112, 6, accent, 3);
        pill(153, 34, 52, "UPDATE");
        text(153, 64, "Latest news", 13);
        lines(153, 80, 128, 3);
        button(153, 122, 89);
        rect(146, 164, 6, 6, accent, 3);
        rect(157, 164, 6, 6, muted, 3);
        rect(168, 164, 6, 6, muted, 3);
        break;

      case "article":
        rect(22, 16, 276, 48, "#232a3c", 6, panelBorder);
        rect(22, 16, 276, 6, accent, 3);
        pill(34, 34, 64, "ARTICLE");
        text(22, 88, "Your article headline", 15);
        lines(22, 106, 270, 5);
        break;

      case "referral":
        rect(24, 26, 272, 128, panel, 9, panelBorder);
        pill(42, 40, 62, "REWARDS");
        text(42, 68, "Invite your friends", 14);
        lines(42, 82, 226, 2);
        rect(42, 112, 156, 22, "#0d1119", 4, panelBorder);
        button(207, 115, 70);
        break;

      // --------------------------------------------------- new design kinds
      case "hero-spotlight":
        labelPill(16, 12, "SPOTLIGHT");
        text(16, 38, "Grow your next", 15);
        text(16, 55, "campaign faster", 15);
        lines(16, 66, 150, 2);
        button(16, 92, 78);
        ghostButton(102, 92, 62);
        chip(16, 118, "Fast start");
        chip(100, 118, "Live status");
        rect(196, 18, 108, 144, panel, 10, panelBorder);
        rect(206, 30, 88, 4, "#232a3c", 2);
        text(206, 52, "$842.10", 13, accent);
        rect(206, 61, 88, 14, ink, 4, panelBorder);
        bars(206, 82, 88, 26);
        rect(206, 114, 88, 14, panel, 4, panelBorder);
        rect(210, 119, 60, 3, muted, 1.2);
        rect(206, 134, 88, 14, panel, 4, panelBorder);
        rect(210, 139, 52, 3, muted, 1.2);
        break;

      case "welcome":
        labelPill(16, 10, "YOUR ACCOUNT");
        text(16, 36, "Welcome back", 15);
        rect(16, 45, 168, 3, muted, 1.5);
        rect(16, 53, 126, 3, muted, 1.5);
        button(16, 66, 80);
        ghostButton(104, 66, 66);
        chip(16, 96, "Balance $84.10");
        chip(116, 96, "3 active orders");
        metricTile(16, 122, 88, 38, "12,480");
        metricTile(112, 122, 88, 38, "36");
        metricTile(208, 122, 88, 38, "$842");
        break;

      case "promo":
        rect(16, 38, 288, 110, "#2a2419", 10, accent);
        labelPill(30, 52, "BONUS");
        text(30, 82, "Get 10% extra on top-ups", 13.5);
        lines(30, 92, 172, 2);
        button(30, 118, 88);
        rect(238, 58, 50, 50, accent, 12);
        text(263, 80, "10%", 12, ink, "middle");
        text(263, 94, "EXTRA", 7, ink, "middle");
        break;

      case "cta-band":
        rect(16, 50, 288, 80, accent, 10);
        text(32, 80, "Ready when you are", 15, ink);
        rect(32, 90, 168, 3, "rgba(11, 16, 32, 0.35)", 1.5);
        rect(32, 103, 96, 17, ink, 5);
        rect(44, 110, 72, 2, accent, 1);
        rect(252, 66, 44, 44, "rgba(11, 16, 32, 0.16)", 22);
        text(274, 94, "\u2192", 18, ink, "middle");
        break;

      case "error":
        text(160, 68, "404", 40, accent, "middle");
        text(160, 92, "This page took a wrong turn", 12.5, foreground, "middle");
        rect(96, 102, 128, 3, muted, 1.5);
        button(96, 118, 62);
        ghostButton(166, 118, 62);
        chip(104, 148, "Dashboard");
        chip(176, 148, "FAQ");
        break;

      case "reviews":
        labelPill(16, 10, "REVIEWS");
        text(88, 20, "What customers say", 12.5);
        quoteCardMini(16, 40, 90, 124);
        quoteCardMini(114, 40, 92, 124);
        quoteCardMini(212, 40, 92, 124);
        break;

      case "trust":
        labelPill(16, 10, "TRUST");
        text(78, 20, "Safe and reliable", 12.5);
        trustBadge(16, 40, 140, 54);
        trustBadge(164, 40, 140, 54);
        trustBadge(16, 102, 140, 54);
        trustBadge(164, 102, 140, 54);
        break;

      case "bento":
        labelPill(16, 10, "BENTO");
        text(74, 20, "One workspace", 12.5);
        rect(16, 36, 288, 66, ink, 9, "#3a3320");
        softBox(28, 46, 22, "\u2726");
        text(60, 63, "Everything in one place", 11.5);
        rect(60, 71, 120, 2.5, muted, 1.2);
        bars(206, 44, 86, 50);
        featureMini(16, 112, 90, 52, "A");
        featureMini(114, 112, 92, 52, "B");
        featureMini(214, 112, 90, 52, "C");
        break;

      case "media-check":
        labelPill(16, 10, "PREVIEW");
        text(90, 20, "See it in action", 12.5);
        text(16, 50, "Everything in", 14);
        text(16, 66, "one dashboard", 14);
        lines(16, 78, 140, 2);
        checkLine(16, 104, 118);
        checkLine(16, 126, 108);
        checkLine(16, 148, 96);
        miniMockup(180, 44, 124, 118);
        break;

      case "faq-split":
        labelPill(16, 10, "FAQ");
        text(62, 20, "Questions, answered", 12.5);
        text(16, 52, "Common", 14);
        text(16, 68, "questions", 14);
        lines(16, 80, 112, 2);
        faqRowMini(156, 40, 148, 34);
        faqRowMini(156, 80, 148, 34);
        faqRowMini(156, 120, 148, 34);
        break;

      case "footer":
        rect(16, 14, 22, 22, accent, 6);
        text(27, 30, "RP", 8, ink, "middle");
        text(46, 30, "RoyalPanel", 11);
        footerColumn(16, 52, 90);
        footerColumn(114, 52, 92);
        footerColumn(212, 52, 92);
        rect(16, 100, 288, 1, panelBorder, 0.5);
        rect(16, 112, 96, 3, muted, 1.5);
        rect(16, 122, 130, 2.5, muted, 1.2);
        chip(226, 112, "FAQ");
        chip(268, 112, "API");
        break;

      case "footer-links":
        labelPill(16, 10, "QUICK LINKS");
        text(96, 20, "Footer navigation", 12.5);
        footerColumn(16, 42, 90);
        footerColumn(114, 42, 92);
        footerColumn(212, 42, 92);
        rect(16, 96, 288, 1, panelBorder, 0.5);
        rect(16, 110, 22, 22, panel, 5, panelBorder);
        rect(44, 110, 22, 22, panel, 5, panelBorder);
        rect(72, 110, 22, 22, panel, 5, panelBorder);
        rect(100, 110, 22, 22, panel, 5, panelBorder);
        rect(16, 146, 110, 3, muted, 1.5);
        rect(220, 146, 84, 3, muted, 1.5);
        break;

      case "contact-split":
        labelPill(16, 10, "SUPPORT");
        text(76, 20, "We can help", 12.5);
        contactOption(16, 40, 146);
        contactOption(16, 82, 146);
        contactOption(16, 124, 146);
        rect(176, 38, 128, 120, panel, 9, panelBorder);
        rect(188, 50, 70, 3, foreground, 1.5);
        rect(188, 60, 100, 2.5, muted, 1.2);
        rect(188, 76, 104, 16, ink, 4, panelBorder);
        rect(188, 100, 104, 16, ink, 4, panelBorder);
        rect(188, 130, 70, 16, accent, 5);
        break;

      case "sla":
        labelPill(16, 10, "RESPONSE TIMES");
        text(118, 20, "Support speed", 12.5);
        slaCard(16, 40, 90, 122, "1h");
        slaCard(114, 40, 92, 122, "4h");
        slaCard(212, 40, 92, 122, "24h");
        break;

      case "topics":
        labelPill(16, 10, "HELP TOPICS");
        text(96, 20, "Browse by topic", 12.5);
        topicTile(16, 40, 140, 54);
        topicTile(164, 40, 140, 54);
        topicTile(16, 104, 140, 54);
        topicTile(164, 104, 140, 54);
        break;

      case "actions":
        labelPill(16, 10, "SHORTCUTS");
        text(86, 20, "What do you need?", 12.5);
        actionTile(16, 40, 140, 56, "$");
        actionTile(164, 40, 140, 56, "+");
        actionTile(16, 106, 140, 56, "#");
        actionTile(164, 106, 140, 56, "?");
        break;

      case "timeline":
        labelPill(16, 10, "ORDER STEPS");
        text(104, 20, "How it works", 12.5);
        timelineStep(16, 40, 0, 150);
        timelineStep(16, 72, 1, 160);
        timelineStep(16, 104, 2, 140);
        timelineStep(16, 136, 3, 150);
        break;

      case "format":
        labelPill(16, 10, "MASS ORDER");
        text(94, 20, "One line per order", 12.5);
        text(16, 46, "Format example", 12);
        rect(16, 56, 116, 2.5, muted, 1.2);
        rect(16, 64, 96, 2.5, muted, 1.2);
        chip(16, 84, "link | service | qty");
        rect(160, 38, 144, 122, ink, 9, panelBorder);
        formatLine(172, 52, 96, true);
        formatLine(172, 70, 110, false);
        formatLine(172, 88, 88, false);
        formatLine(172, 106, 116, false);
        formatLine(172, 124, 100, false);
        rect(172, 142, 60, 10, accent, 4);
        break;

      case "status":
        labelPill(16, 10, "ORDER STATUS");
        text(96, 20, "What each status means", 12.5);
        statusTile(16, 38, 140, 54, true);
        statusTile(164, 38, 140, 54, false);
        statusTile(16, 100, 140, 54, false);
        statusTile(164, 100, 140, 54, false);
        break;

      case "payment":
        labelPill(16, 10, "ADD FUNDS");
        text(84, 20, "Three simple steps", 12.5);
        numberedRow(16, 40, 146);
        numberedRow(16, 72, 146);
        numberedRow(16, 104, 146);
        rect(180, 38, 124, 120, panel, 9, panelBorder);
        rect(190, 50, 60, 3, foreground, 1.5);
        methodRow(190, 62, 104, "$");
        methodRow(190, 88, 104, "C");
        methodRow(190, 114, 104, "B");
        methodRow(190, 140, 104, "W");
        break;

      case "benefits":
        labelPill(16, 10, "BENEFITS");
        text(76, 20, "Why subscribers stay", 12.5);
        benefitRow(16, 42, 120, 130);
        benefitRow(16, 72, 112, 120);
        benefitRow(16, 102, 124, 118);
        rect(184, 38, 120, 120, panel, 9, panelBorder);
        rect(196, 50, 64, 3, foreground, 1.5);
        rect(196, 60, 92, 2.5, muted, 1.2);
        rect(196, 68, 80, 2.5, muted, 1.2);
        button(196, 130, 96);
        break;

      case "empty":
        softBox(144, 28, 32);
        text(160, 84, "No orders yet", 14, foreground, "middle");
        rect(96, 94, 128, 3, muted, 1.5);
        rect(112, 103, 96, 2.5, muted, 1.2);
        button(96, 120, 64);
        ghostButton(168, 120, 64);
        chip(112, 150, "Browse services");
        break;

      case "articles":
        labelPill(16, 10, "FROM THE BLOG");
        text(110, 20, "Latest guides", 12.5);
        rect(16, 36, 288, 52, panel, 8, panelBorder);
        labelPill(26, 44, "GUIDE");
        text(26, 74, "A practical campaign checklist", 11);
        rect(26, 80, 150, 2.5, muted, 1.2);
        articleMini(16, 96, 90, 68);
        articleMini(114, 96, 92, 68);
        articleMini(212, 96, 92, 68);
        break;

      case "article-header":
        labelPill(16, 10, "ARTICLE");
        text(72, 20, "Updated this week", 10.5);
        text(16, 48, "A clearer way to plan", 18);
        text(16, 70, "your next campaign", 18);
        rect(16, 82, 260, 3, muted, 1.5);
        rect(16, 91, 220, 3, muted, 1.5);
        button(16, 108, 80);
        ghostButton(104, 108, 68);
        avatarRow(16, 140);
        break;

      case "newsletter":
        rect(16, 42, 288, 96, ink, 10, panelBorder);
        labelPill(30, 56, "NEWSLETTER");
        text(30, 84, "New guides in your inbox", 13);
        rect(30, 92, 140, 3, muted, 1.5);
        rect(30, 108, 146, 18, "#0d1119", 5, panelBorder);
        rect(38, 115, 80, 3, muted, 1.2);
        button(184, 108, 88);
        break;

      case "toc":
        labelPill(16, 10, "ON THIS PAGE");
        text(104, 20, "Jump to a section", 12.5);
        text(16, 52, "Contents", 14);
        lines(16, 64, 110, 2);
        tocRow(160, 38, 144, 0);
        tocRow(160, 68, 144, 1);
        tocRow(160, 98, 144, 2);
        tocRow(160, 128, 144, 3);
        break;

      case "code":
        labelPill(16, 10, "QUICK START");
        text(92, 20, "Connect in three steps", 12.5);
        numberedRow(16, 40, 140);
        numberedRow(16, 72, 140);
        numberedRow(16, 104, 140);
        codeBlock(172, 38, 132, 122);
        break;

      case "endpoints":
        labelPill(16, 10, "ENDPOINTS");
        text(84, 20, "API reference", 12.5);
        endpointRow(16, 38, 288, "GET");
        endpointRow(16, 64, 288, "POST");
        endpointRow(16, 90, 288, "POST");
        endpointRow(16, 116, 288, "POST");
        endpointRow(16, 142, 288, "GET");
        break;

      case "tiers":
        labelPill(16, 10, "COMMISSIONS");
        text(100, 20, "Earn more as you grow", 12.5);
        tierColumn(16, 40, 90, 124, "1", "10%", false);
        tierColumn(114, 40, 92, 124, "2", "15%", true);
        tierColumn(212, 40, 92, 124, "3", "20%", false);
        break;

      case "compare":
        labelPill(16, 10, "COMPARE");
        text(74, 20, "Child panel options", 12.5);
        text(20, 40, "WHAT YOU GET", 7, muted);
        text(196, 40, "STANDARD", 7, accent, "middle");
        text(268, 40, "PRO", 7, accent, "middle");
        compareRow(16, 50, 288);
        compareRow(16, 76, 288);
        compareRow(16, 102, 288);
        compareRow(16, 128, 288);
        break;

      case "ribbon":
        labelPill(16, 10, "RESULTS");
        text(72, 20, "Numbers that matter", 12.5);
        rect(16, 44, 288, 96, panel, 10, panelBorder);
        rect(88, 58, 1, 68, panelBorder, 0.5);
        rect(160, 58, 1, 68, panelBorder, 0.5);
        rect(232, 58, 1, 68, panelBorder, 0.5);
        text(20, 84, "50K+", 15, accent);
        text(92, 84, "500+", 15, accent);
        text(164, 84, "99%", 15, accent);
        text(236, 84, "24/7", 15, accent);
        rect(20, 94, 54, 2.5, muted, 1.2);
        rect(92, 94, 48, 2.5, muted, 1.2);
        rect(164, 94, 52, 2.5, muted, 1.2);
        rect(236, 94, 44, 2.5, muted, 1.2);
        rect(20, 104, 38, 2.5, muted, 1.2);
        rect(92, 104, 34, 2.5, muted, 1.2);
        rect(164, 104, 40, 2.5, muted, 1.2);
        rect(236, 104, 30, 2.5, muted, 1.2);
        break;

      case "auth":
        rect(16, 20, 142, 144, "#2a261d", 10, accent);
        labelPill(30, 36, "ACCOUNT");
        text(30, 66, "Welcome back.", 14);
        rect(30, 76, 96, 2.5, muted, 1.2);
        rect(30, 84, 78, 2.5, muted, 1.2);
        rect(30, 108, 98, 18, accent, 6);
        rect(42, 115, 74, 2, ink, 1);
        text(30, 146, "New here? Create an account", 8, muted);
        authRow(172, 34, 112);
        authRow(172, 82, 112);
        authRow(172, 130, 112);
        break;

      case "band":
        rect(16, 34, 288, 112, "#151b28", 10, panelBorder);
        labelPill(30, 48, "INTRO");
        text(30, 76, "Updates, guides and ideas", 13);
        rect(30, 84, 190, 3, muted, 1.5);
        button(30, 102, 84);
        ghostButton(122, 102, 66);
        chip(30, 128, "Service updates");
        chip(112, 128, "Growth guides");
        break;

      case "platforms":
        labelPill(128, 10, "PLATFORMS");
        text(160, 38, "Every major platform", 14, foreground, "middle");
        rect(102, 47, 116, 3, muted, 1.5);
        platformChip(16, 60, "IG");
        platformChip(115, 60, "TT");
        platformChip(214, 60, "YT");
        platformChip(16, 102, "TG");
        platformChip(115, 102, "FB");
        platformChip(214, 102, "X");
        rect(16, 150, 288, 2.5, muted, 1);
        break;

      case "checks":
        labelPill(16, 10, "CHECKLIST");
        text(96, 20, "Before you order", 12.5);
        checkCell(16, 38, 90, 50);
        checkCell(114, 38, 92, 50);
        checkCell(214, 38, 90, 50);
        checkCell(16, 96, 90, 50);
        checkCell(114, 96, 92, 50);
        checkCell(214, 96, 90, 50);
        rect(16, 158, 62, 3, accent, 1.5);
        break;

      default:
        throw new Error("Unknown section preview: " + kind);
    }

    return '<svg class="bld-section-preview" ' +
      'xmlns="http://www.w3.org/2000/svg" ' +
      'viewBox="0 0 320 180" aria-hidden="true" ' +
      'focusable="false">' + markup + "</svg>";
  }

  function decorate(editor) {
    var manager = editor.BlockManager;
    var categories = manager.getCategories();

    ENTRIES.forEach(function (entry) {
      var block = manager.get(entry[0]);
      if (!block) return;

      var group = groupById(entry[2]);
      var categoryId = "library-" + group.id;
      var category = categories.get(categoryId);

      if (!category) {
        category = categories.add({
          id: categoryId,
          label: group.label,
          open: group.id !== "basics" && group.id !== "developer"
        });
      }

      var attributes = Object.assign({}, block.get("attributes") || {}, {
        "data-id": entry[0],
        "data-library-group": group.id,
        "data-library-kind": isSection(entry) ? "section" : "element"
      });

      var updates = {
        label: entry[1],
        category: category,
        attributes: attributes,
        readyMade: readyMadeIds.has(entry[0]),
        bldLibraryEntry: entry
      };

      if (isSection(entry)) {
        updates.media = previewSvg(entry[3]);
      }

      block.set(updates);
    });
  }

  function orderedBlocks(editor) {
    decorate(editor);

    var known = [];
    var unknown = [];

    editor.BlockManager.getAll().each(function (block) {
      var entry = entryById(block.get("id"));
      if (entry) known.push(block);
      else unknown.push(block);
    });

    known.sort(function (left, right) {
      var leftEntry = entryById(left.get("id"));
      var rightEntry = entryById(right.get("id"));
      var groupDifference =
        GROUPS.indexOf(groupById(leftEntry[2])) -
        GROUPS.indexOf(groupById(rightEntry[2]));

      return groupDifference ||
        ENTRIES.indexOf(leftEntry) - ENTRIES.indexOf(rightEntry);
    });

    return known.concat(unknown);
  }

  function matchesQuery(entry, value) {
    if (!entry) return false;

    var query = String(value || "").trim().toLowerCase();
    if (!query) return true;

    var group = groupById(entry[2]);
    var haystack = [
      entry[0], entry[1], group.label, entry[4]
    ].join(" ").toLowerCase();

    return query.split(/\s+/).every(function (token) {
      var candidates = [token].concat(SYNONYMS[token] || []);
      return candidates.some(function (candidate) {
        return haystack.indexOf(candidate) !== -1;
      });
    });
  }

  // Per-page starting points. The first entry is the best page-specific
  // section; every section documented for that page is listed.
  var RECOMMENDED = {
    dashboard: [
      "section-welcome-panel", "section-quick-actions", "section-account-highlights",
      "section-status-legend", "section-getting-started", "section-how-it-works",
      "full-dashboard-preset", "section-trust-badges", "section-testimonials",
      "section-stats-ribbon", "section-bento-features", "section-media-checklist",
      "section-hero-spotlight", "section-cta-band", "section-referral-share",
      "section-bonus-banner"
    ],
    neworder: [
      "section-order-timeline", "section-order-format", "section-order-guide",
      "section-how-it-works", "section-hero-spotlight", "section-cta-band",
      "section-trust-guarantees"
    ],
    massorder: [
      "section-order-format", "section-order-timeline", "section-order-guide",
      "section-how-it-works", "section-hero-spotlight"
    ],
    orders: [
      "section-status-legend", "section-empty-orders", "section-order-status-guide",
      "section-trust-badges", "section-quick-actions", "section-hero-spotlight",
      "section-support-channels"
    ],
    "completed-orders": [
      "section-status-legend", "section-empty-orders", "section-order-status-guide"
    ],
    refill: [
      "section-status-legend", "section-order-status-guide",
      "section-trust-guarantees", "section-support-channels"
    ],
    addfunds: [
      "section-payment-steps", "section-bonus-banner", "section-trust-badges",
      "section-faq-split", "section-testimonials", "section-hero-spotlight",
      "section-cta-band", "section-quick-actions", "section-funds-guide",
      "section-payment-methods", "section-coupon-guide"
    ],
    transferfunds: [
      "section-payment-steps", "section-payment-methods", "section-funds-guide"
    ],
    kupon: [
      "section-payment-steps", "section-bonus-banner", "section-coupon-guide",
      "section-payment-methods"
    ],
    tickets: [
      "section-support-sla", "section-before-contact", "section-help-topics",
      "section-empty-orders", "section-quick-actions", "section-support-guide",
      "section-support-channels", "section-help-intro"
    ],
    viewticket: [
      "section-support-sla", "section-before-contact", "section-help-topics",
      "section-support-guide", "section-support-channels"
    ],
    login: [
      "section-account-help", "section-hero-spotlight", "section-trust-badges",
      "section-testimonials", "section-stats-ribbon", "section-platform-showcase",
      "section-account-security", "hero-section"
    ],
    signup: [
      "section-signup-intro", "section-hero-spotlight", "section-trust-badges",
      "section-testimonials", "section-stats-ribbon", "section-platform-showcase",
      "section-account-security"
    ],
    resetpassword: ["section-account-security"],
    verify: ["section-account-security"],
    api: [
      "section-api-quickstart", "section-api-endpoints", "section-media-checklist",
      "section-bento-features", "section-hero-spotlight", "section-quick-actions",
      "section-cta-band", "section-api-guide", "section-api-examples",
      "section-reseller-benefits"
    ],
    affiliates: [
      "section-affiliate-tiers", "section-referral-share", "section-testimonials",
      "section-bento-features", "section-pricing-plans", "section-cta-band",
      "section-account-highlights", "section-referral-guide",
      "section-reseller-benefits"
    ],
    "child-panels": [
      "section-reseller-compare", "section-pricing-plans",
      "section-bento-features", "section-testimonials", "section-faq-split",
      "section-media-checklist", "section-cta-band", "section-reseller-guide",
      "section-reseller-benefits"
    ],
    services: [
      "section-hero-spotlight", "section-media-checklist",
      "section-bento-features", "section-pricing-plans", "section-testimonials",
      "section-faq-split", "section-stats-ribbon", "section-cta-band",
      "template-services-grid", "section-platform-showcase",
      "section-service-benefits", "section-trust-guarantees"
    ],
    faq: [
      "section-faq-split", "section-help-topics", "section-support-sla",
      "section-stats-ribbon", "section-testimonials", "section-trust-badges",
      "section-contact-split", "section-cta-band", "section-help-intro",
      "template-faq-section", "section-support-channels"
    ],
    terms: [
      "section-legal-toc", "section-faq-split", "section-contact-split",
      "section-cta-band", "section-terms-intro"
    ],
    blog: [
      "section-article-grid", "section-newsletter-cta", "section-cta-band",
      "section-news-intro", "template-blog-page"
    ],
    blogpost: [
      "section-article-header", "section-newsletter-cta", "section-cta-band",
      "section-article-callout"
    ],
    subscriptions: [
      "section-subscription-benefits", "section-order-timeline",
      "section-pricing-plans", "section-faq-split", "section-bento-features",
      "section-subscription-guide"
    ],
    dripfeeds: [
      "section-subscription-benefits", "section-order-timeline",
      "section-pricing-plans", "section-subscription-guide"
    ],
    header: ["section-header-promo"],
    footer: [
      "section-footer-mega", "section-contact-split", "section-footer-help",
      "section-footer-links"
    ],
    "404": [
      "section-error-hero", "section-contact-split", "section-trust-badges",
      "section-cta-band", "section-support-channels"
    ]
  };
  function isRecommended(blockId, page) {
    return (RECOMMENDED[page] || []).indexOf(blockId) !== -1;
  }

  // Render only library-authored native component definitions. The sandboxed
  // iframe has no scripts, forms, navigation, or access to the editor session.
  function createPreviewDocument(content, palette) {
    var doc = document.implementation.createHTMLDocument("Section design preview");
    var tags = new Set(["div", "section", "article", "p", "span", "h1", "h2", "h3", "h4",
      "h5", "h6", "a", "ul", "ol", "li", "strong", "em", "br", "img", "pre", "code"]);
    var count = 0;
    function append(parent, definition, depth) {
      if (depth > 20 || count++ > 600 || !definition || typeof definition !== "object") return;
      if (Array.isArray(definition)) {
        definition.forEach(function (child) { append(parent, child, depth + 1); });
        return;
      }
      var tag = String(definition.tagName || "div").toLowerCase();
      if (!tags.has(tag)) tag = "div";
      var element = doc.createElement(tag);
      var styles = definition.style || {};
      if (typeof styles === "object") Object.keys(styles).forEach(function (name) {
        var value = String(styles[name]);
        if (/^[a-z-]+$/.test(name) && !/url\s*\(|expression\s*\(|@import|[<>]/i.test(value)) {
          element.style.setProperty(name, value);
        }
      });
      if (tag === "a") element.setAttribute("aria-disabled", "true");
      if (tag === "img") {
        var attrs = definition.attributes || {};
        if (attrs.src === "/assets/images/builder/image-placeholder.svg") element.src = attrs.src;
        element.alt = String(attrs.alt || "");
      }
      if (typeof definition.content === "string") element.textContent = definition.content;
      if (Array.isArray(definition.components)) append(element, definition.components, depth + 1);
      parent.appendChild(element);
    }
    var style = doc.createElement("style");
    var variables = "";
    var names = ["--text-primary", "--smm-text", "--card-bg", "--smm-surface",
      "--border-color", "--smm-border", "--primary-color", "--smm-primary",
      "--primary-bg", "--smm-accent", "--accent-color", "--smm-secondary"];
    names.forEach(function (name) {
      var value = palette && palette[name];
      if (/^#[0-9a-f]{6}$/i.test(value || "")) variables += name + ":" + value + ";";
    });
    style.textContent = ":root{" + variables + "}*{box-sizing:border-box}" +
      "html,body{margin:0;background:var(--primary-bg,#020204);color:var(--text-primary,#f1f5f9);" +
      "font-family:Inter,system-ui,sans-serif}body{padding:16px}a{pointer-events:none}";
    doc.head.appendChild(style);
    append(doc.body, content, 0);
    return "<!doctype html>" + doc.documentElement.outerHTML;
  }

  function matchesGoal(entry, goal) {
    if (!entry) return false;
    if (!goal || goal === "all") return true;
    return groupById(entry[2]).goals.indexOf(goal) !== -1;
  }

  window.ThemeBuilderSectionLibrary = {
    groups: GROUPS,
    entries: ENTRIES,
    entryById: entryById,
    isSection: isSection,
    previewSvg: previewSvg,
    decorate: decorate,
    orderedBlocks: orderedBlocks,
    matchesQuery: matchesQuery,
    matchesGoal: matchesGoal,
    detailsById: detailsById,
    isReadyMade: isReadyMade,
    readyMadeIds: readyMadeIds,
    isRecommended: isRecommended,
    createPreviewDocument: createPreviewDocument
  };
})();
