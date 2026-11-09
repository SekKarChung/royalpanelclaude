/**
 * Design pack A - marketing, content, legal, footer and 404 ready-made
 * sections. See BUILDER_V7_SECTION_LIBRARY_SPEC.md.
 *
 * Each installer receives (editor, ui) where ui is
 * window.ThemeBuilderDesignCore. Use ui.applyBlock(...) for both overrides of
 * existing block ids and new ids. Loaded after section-design-core.js and
 * before smm-blocks.js installs the library.
 *
 * The shared core owns the visual language (tokens, primitives, composers);
 * this file only supplies content, composition and plain-language copy for
 * non-technical shop owners. All colours resolve from theme tokens, so every
 * design follows the active palette automatically.
 */
(function () {
  "use strict";

  var core = window.ThemeBuilderDesignCore;
  if (!core) return;

  core.register(function (editor, ui) {
    var T = ui.T;

    // ---------------------------------------------------------- local notes
    // Small composition helpers: the core has no "footnote" or inline link
    // primitive, and these only arrange existing core nodes.
    function addNote(component, text) {
      if (!component || !component.components) return component;
      component.components.push(ui.para(text, {
        "font-size": "12.5px",
        "line-height": "1.6",
        "color": T.muted,
        "margin-top": "-6px"
      }));
      return component;
    }

    function miniLink(label, href) {
      return ui.node("a", {
        display: "inline-flex",
        "align-items": "center",
        "min-height": "32px",
        color: T.ink,
        "font-size": "13px",
        "font-weight": "600",
        "text-decoration": "none",
        "line-height": "1.45",
        "opacity": "0.86"
      }, null, label, { href: href || "#" });
    }

    function qaCard(question, answer) {
      return ui.card([
        ui.heading(question, {
          "font-size": "16px",
          "letter-spacing": "-0.01em",
          "line-height": "1.35"
        }, "h3"),
        ui.para(answer, {
          "font-size": "13.5px",
          "line-height": "1.65",
          color: T.muted
        })
      ], { "min-height": "100%" });
    }

    function methodCard(glyph, title, text, meta) {
      return ui.card([
        ui.row([
          ui.iconTile(glyph, "accent", 38),
          ui.pill(meta || "Instant", "soft")
        ], { gap: "10px", "justify-content": "space-between" }),
        ui.heading(title, {
          "font-size": "16.5px",
          "letter-spacing": "-0.01em",
          "line-height": "1.35"
        }, "h3"),
        ui.para(text, {
          "font-size": "13.5px",
          "line-height": "1.62",
          color: T.muted
        })
      ]);
    }

    // ================================================== new ready-made sections

    // Spotlight hero: the "first screen" for marketing and account pages. The
    // product mockup beside the copy shows the panel without external images.
    ui.applyBlock(editor, "section-hero-spotlight", "Spotlight hero",
      ui.hero({
        label: "Spotlight hero",
        eyebrow: "Social media growth, made simple",
        title: "Grow your audience without the guesswork",
        description: "Order the services you need, watch every order move in " +
          "real time, and keep your balance and support in one calm dashboard.",
        primaryLabel: "Browse services",
        primaryHref: "/services",
        secondaryLabel: "See how it works",
        secondaryHref: "/faq",
        chips: [
          { label: "Orders start in minutes" },
          { label: "Refill protection" },
          { label: "Real human support" }
        ],
        aside: ui.mockup("dashboard")
      }), { family: "hero" });

    // Bento features: one dark spotlight card plus three supporting cards.
    ui.applyBlock(editor, "section-bento-features", "Bento features",
      ui.bento({
        label: "Bento features",
        eyebrow: "Built for daily work",
        title: "Everything you need to run a campaign",
        description: "A simple view of your orders, your balance and the " +
          "results that matter, without spreadsheets or guesswork.",
        spotlight: {
          eyebrow: "Your account",
          title: "One dashboard for every order",
          text: "Place an order, follow delivery and check your balance " +
            "without leaving the page you are working on.",
          action: ui.arrowLink("Open your dashboard", "/dashboard")
        },
        items: [
          {
            icon: "01",
            title: "Clear pricing",
            text: "See the price and quantity for every service before you " +
              "order, with no hidden extras."
          },
          {
            icon: "02",
            title: "Live progress",
            text: "Follow each order from pending to complete and know " +
              "exactly where things stand."
          },
          {
            icon: "03",
            title: "Fast help",
            text: "Open a ticket from the same account and keep the whole " +
              "conversation in one place."
          }
        ]
      }), { family: "services" });

    // Customer reviews: three quote cards with stars, initials and roles.
    ui.applyBlock(editor, "section-testimonials", "Customer reviews",
      ui.testimonials({
        label: "Customer reviews",
        eyebrow: "Reviews",
        title: "What customers say",
        description: "Feedback from people who use the panel every week. " +
          "Replace these examples with reviews from your own customers.",
        items: [
          {
            quote: "I moved my weekly orders here and finally stopped chasing " +
              "updates. Everything is on one page.",
            initials: "MR",
            name: "Maya R.",
            role: "Small agency owner",
            stars: 5
          },
          {
            quote: "The order form is easy enough to use from my phone, and " +
              "support replies in the same place.",
            initials: "JT",
            name: "Jordan T.",
            role: "Content creator",
            stars: 5
          },
          {
            quote: "Balance, refills and order history all live in one " +
              "account. My whole team can follow the same numbers.",
            initials: "AK",
            name: "Amir K.",
            role: "Marketing lead",
            stars: 5
          }
        ],
        note: "Example reviews only. Edit the names and quotes before you publish."
      }), { family: "proof" });

    // Pricing plans: three plans with the middle one featured.
    ui.applyBlock(editor, "section-pricing-plans", "Pricing plans",
      ui.pricing({
        label: "Pricing plans",
        eyebrow: "Plans",
        title: "Simple plans for every stage",
        description: "Start small and move up when your campaigns grow. " +
          "Every plan includes the same easy ordering and support.",
        plans: [
          {
            name: "Starter",
            price: "$19",
            period: "per month",
            badge: "Try it out",
            features: [
              "One campaign at a time",
              "Standard delivery speed",
              "Order history and tracking",
              "Help centre access"
            ],
            ctaLabel: "Start small",
            ctaHref: "/services",
            note: "Best for testing a new platform."
          },
          {
            name: "Growth",
            price: "$49",
            period: "per month",
            badge: "Most popular",
            featured: true,
            features: [
              "Up to five campaigns",
              "Faster delivery options",
              "Refill protection on eligible services",
              "Priority support replies",
              "Weekly performance summary"
            ],
            ctaLabel: "Choose Growth",
            ctaHref: "/services",
            note: "Best for active creators and shops."
          },
          {
            name: "Agency",
            price: "$99",
            period: "per month",
            badge: "For teams",
            features: [
              "Unlimited campaign slots",
              "Bulk and scheduled orders",
              "Child panel and API access",
              "Dedicated support channel"
            ],
            ctaLabel: "Talk to us",
            ctaHref: "/tickets",
            note: "Best for teams and resellers."
          }
        ],
        note: "Example prices. Edit the plans, prices and features to match " +
          "what you sell."
      }), { family: "services" });

    // Call to action band: bright accent band that works near a page's end.
    ui.applyBlock(editor, "section-cta-band", "Call to action band",
      ui.ctaBand({
        label: "Call to action band",
        eyebrow: "Ready when you are",
        title: "Start your next campaign in minutes",
        description: "Add funds, pick a service and place your order. You can " +
          "follow every step from your dashboard.",
        buttonLabel: "Place your first order",
        buttonHref: "/neworder",
        linkLabel: "Talk to support",
        linkHref: "/tickets"
      }), { family: "hero" });

    // Questions and answers: sticky-free split with five real Q/A pairs.
    ui.applyBlock(editor, "section-faq-split", "Questions and answers",
      ui.faqSplit({
        label: "Questions and answers",
        eyebrow: "Questions",
        title: "Questions, answered",
        description: "The short answers to what customers ask most. Still " +
          "stuck? Open a ticket and a person will help.",
        items: [
          {
            q: "How do I place my first order?",
            a: "Pick a service, read the description, then paste the link " +
              "and quantity in the order form. Your order appears on the " +
              "Orders page as soon as it is submitted."
          },
          {
            q: "How long does delivery take?",
            a: "Most orders start within a few minutes. Each service page " +
              "shows a typical delivery speed, and your order page shows live " +
              "progress."
          },
          {
            q: "What happens if an order fails?",
            a: "Open the order on the Orders page and use the refill option " +
              "when the service includes refill protection. If you need more " +
              "help, send a ticket with the order ID."
          },
          {
            q: "Which payment methods can I use?",
            a: "The Add funds page lists every payment option available right " +
              "now, along with the minimum top-up for each one."
          },
          {
            q: "How do I reach support?",
            a: "Open a support ticket with the order ID or payment reference. " +
              "That gives the team everything they need to help you quickly."
          }
        ],
        action: ui.arrowLink("Visit the help centre", "/faq")
      }), { family: "faq" });

    // Article grid: featured-first layout with four editable posts.
    ui.applyBlock(editor, "section-article-grid", "Article grid",
      ui.articleGrid({
        label: "Article grid",
        eyebrow: "From the blog",
        title: "Guides to help you grow",
        description: "Practical articles about planning campaigns, choosing " +
          "services and reading your results.",
        featuredFirst: true,
        items: [
          {
            tag: "Guide",
            meta: "6 min read",
            title: "How to choose the right service for your first campaign",
            excerpt: "A simple checklist for matching a service to your goal, " +
              "your budget and the platform you want to grow.",
            href: "/blog",
            linkLabel: "Read the guide"
          },
          {
            tag: "Tips",
            meta: "4 min read",
            title: "Five ways to get more from every order",
            excerpt: "Small choices about quantity, timing and links that make " +
              "each order go further.",
            href: "/blog"
          },
          {
            tag: "Platform",
            meta: "5 min read",
            title: "Instagram growth this year: what still works",
            excerpt: "What changed recently, and how to plan posts, reels and " +
              "profile visits around it.",
            href: "/blog"
          },
          {
            tag: "Update",
            meta: "3 min read",
            title: "New in the panel: faster refills and clearer order pages",
            excerpt: "A short tour of the latest improvements to orders, " +
              "refills and balance top-ups.",
            href: "/blog"
          }
        ]
      }), { family: "content" });

    // Article header: the top of a blog post.
    ui.applyBlock(editor, "section-article-header", "Article header",
      ui.articleHeader({
        label: "Article header",
        tag: "Growth guide",
        meta: "Updated this week \u00B7 7 min read",
        title: "How to plan a social media campaign that lands",
        lead: "A plain-language walkthrough: pick the right service, set a " +
          "realistic budget and know what to check after delivery.",
        actions: [
          ui.btn("Browse services", "/services", "primary"),
          ui.btn("Back to all guides", "/blog", "ghost")
        ]
      }), { family: "content" });

    // Newsletter signup: band with a layout-only note (no real form).
    ui.applyBlock(editor, "section-newsletter-cta", "Newsletter signup",
      ui.newsletter({
        label: "Newsletter signup",
        eyebrow: "Newsletter",
        title: "New guides in your inbox",
        description: "One short email a month with practical tips, panel " +
          "updates and the occasional offer.",
        placeholder: "you@example.com",
        buttonLabel: "Subscribe",
        buttonHref: "/blog",
        note: "Layout only: this design does not send email yet. Connect " +
          "your newsletter tool when you are ready."
      }), { family: "content" });

    // Document contents: six numbered topics for a legal page, plus a note.
    ui.applyBlock(editor, "section-legal-toc", "Document contents",
      addNote(ui.toc({
      label: "Document contents",
      eyebrow: "Contents",
      title: "What this page covers",
      description: "Read the section that matters to you, or scroll down for " +
        "the full document.",
      items: [
        "Using the panel and your account",
        "Orders, delivery and limitations",
        "Payments, balance and top-ups",
        "Refills, cancellations and refunds",
        "Privacy and account security",
        "Changes to these terms"
      ],
      action: ui.arrowLink("Read the full terms", "#")
      }), "Tip: keep these topic names in the same order as the headings " +
        "below so the contents stay accurate."), { family: "content" });

    // Full footer: brand, socials, three link columns and the legal bar.
    ui.applyBlock(editor, "section-footer-mega", "Full footer",
      ui.megaFooter({
        label: "Full footer",
        brand: "RoyalPanel",
        brandGlyph: "RP",
        tagline: "Simple social media services, clear order tracking and " +
          "support that answers.",
        socials: ["IG", "TT", "YT", "TG"],
        columns: [
          {
            title: "Services",
            links: [
              { label: "All services", href: "/services" },
              { label: "Place an order", href: "/neworder" },
              { label: "Mass order", href: "/massorder" },
              { label: "Packages and plans", href: "/services" }
            ]
          },
          {
            title: "Your account",
            links: [
              { label: "Dashboard", href: "/dashboard" },
              { label: "Orders", href: "/orders" },
              { label: "Add funds", href: "/addfunds" },
              { label: "Affiliates", href: "/affiliates" }
            ]
          },
          {
            title: "Help",
            links: [
              { label: "Help centre", href: "/faq" },
              { label: "Open a ticket", href: "/tickets" },
              { label: "API documentation", href: "/api" },
              { label: "Blog", href: "/blog" }
            ]
          }
        ],
        legal: ["Terms of service", "Privacy policy", "Cookies"]
      }), { family: "contact" });

    // Page not found: centered recovery state with popular page chips. The
    // composer keeps the eyebrow at the start of the stack, so centre it here
    // to match the centered heading, text and actions.
    var pageNotFound = ui.errorHero({
      label: "Page not found",
      eyebrow: "404 \u00B7 Page not found",
      title: "This page took a wrong turn",
      description: "The link may be out of date or the page has moved. Jump " +
        "back to a popular page below, or ask support and we will point you " +
        "in the right direction.",
      actions: [
        ui.btn("Back to services", "/services", "primary"),
        ui.btn("Open support", "/tickets", "ghost")
      ],
      links: ["Dashboard", "New order", "Add funds", "Help centre", "API"]
    });
    if (pageNotFound.components && pageNotFound.components[0] &&
        pageNotFound.components[0].components &&
        pageNotFound.components[0].components[0] &&
        pageNotFound.components[0].components[0].style) {
      pageNotFound.components[0].components[0].style["align-self"] = "center";
    }
    ui.applyBlock(editor, "section-error-hero", "Page not found",
      pageNotFound, { family: "hero" });

    // Contact split: support options beside an order mockup, no fake form.
    ui.applyBlock(editor, "section-contact-split", "Contact and support options",
      ui.mediaChecklist({
        label: "Contact and support options",
        tone: "band",
        eyebrow: "Contact",
        title: "Talk to a person, not a maze",
        description: "Pick the option that fits your question. The help centre " +
          "answers most things in under a minute, and a ticket brings a real " +
          "person in.",
        items: [
          {
            title: "Open a support ticket",
            text: "Best for order problems or payment questions. Include the " +
              "order ID so the team can check straight away."
          },
          {
            title: "Search the help centre",
            text: "Answers about ordering, delivery, refills and balance, " +
              "written in plain language."
          },
          {
            title: "Check your order page",
            text: "The Orders page shows the latest status and delivery " +
              "progress for every order you have placed."
          }
        ],
        action: ui.btn("Go to support", "/tickets", "primary"),
        mockup: "orders"
      }), { family: "contact" });

    // Product preview: dashboard mockup with three practical checks.
    ui.applyBlock(editor, "section-media-checklist", "Product preview and checklist",
      ui.mediaChecklist({
        label: "Product preview and checklist",
        eyebrow: "Your dashboard",
        title: "See every order in one place",
        description: "The dashboard keeps your orders, balance and support in " +
          "a single view, so you always know what is running.",
        items: [
          {
            title: "Live order status",
            text: "From pending to complete, each order shows its current " +
              "stage and delivery progress."
          },
          {
            title: "Balance and spending",
            text: "See your current balance and recent top-ups without " +
              "opening another page."
          },
          {
            title: "Support in the same place",
            text: "Open a ticket from your account and follow the reply " +
              "without leaving the dashboard."
          }
        ],
        action: ui.btn("Open your dashboard", "/dashboard", "primary"),
        mockup: "dashboard"
      }), { family: "services" });

    // Results ribbon: four compact numbers in one joined strip.
    ui.applyBlock(editor, "section-stats-ribbon", "Results ribbon",
      ui.metrics({
        label: "Results ribbon",
        variant: "ribbon",
        eyebrow: "By the numbers",
        title: "The panel at a glance",
        description: "A quick look at the service at work. Every figure below " +
          "is an example you can edit to match your own results.",
        items: [
          { value: "12,480", label: "Orders delivered" },
          { value: "98.6%", label: "Completed without issues" },
          { value: "4.9/5", label: "Average customer rating" },
          { value: "24/7", label: "Support inbox open" }
        ],
        action: ui.arrowLink("Browse our services", "/services")
      }), { family: "stats" });

    // Trust badges: four short reassurance cards for sign-in and checkout.
    ui.applyBlock(editor, "section-trust-badges", "Trust badges",
      ui.trustStrip({
        label: "Trust badges",
        tone: "plain",
        title: "Safe to order, easy to trust",
        items: [
          {
            icon: "\u2713",
            title: "Secure checkout",
            text: "Payments are handled by trusted providers with encrypted " +
              "checkout."
          },
          {
            icon: "\u21BB",
            title: "Refill protection",
            text: "Eligible services include a refill window if delivery drops " +
              "sooner than expected."
          },
          {
            icon: "\u2726",
            title: "Private account",
            text: "We never ask for your social media password. All we need is " +
              "the public link."
          },
          {
            icon: "\u2605",
            title: "Real support",
            text: "Tickets are answered by people who know the panel, usually " +
              "within a few hours."
          }
        ]
      }), { family: "proof" });

    // ============================================ redesigned existing sections

    // Welcome banner: the historical hero contract (h1, gradient, padded
    // anchor) stays in place through ui.hero.
    ui.applyBlock(editor, "hero-section", "Welcome banner",
      ui.hero({
        label: "Welcome banner",
        eyebrow: "Welcome",
        title: "Your social media, one simple panel",
        description: "Order the services you use every week, follow every " +
          "delivery and keep your balance, orders and support in one place.",
        primaryLabel: "Explore services",
        primaryHref: "/services",
        secondaryLabel: "See how ordering works",
        secondaryHref: "/faq",
        chips: [
          { label: "Orders start in minutes" },
          { label: "Refill protection" },
          { label: "Support in your account" }
        ],
        aside: ui.card([
          ui.row([
            ui.iconTile("\u2726", "accent", 40),
            ui.stack([
              ui.txt("strong", "Your panel at a glance", {
                "font-size": "14.5px",
                "font-weight": "750",
                "line-height": "1.3"
              }),
              ui.txt("span", "Everything below is one click away", {
                "font-size": "12px",
                "color": T.muted,
                "line-height": "1.4"
              })
            ], { gap: "2px" })
          ], { gap: "12px" }),
          ui.checkRow("Orders and balance", "See what is running and what is left to spend."),
          ui.checkRow("Support in one place", "Open a ticket without leaving your account."),
          ui.checkRow("Refills that make sense", "Request a refill straight from the order.")
        ])
      }), { family: "hero" });

    // Feature cards row: stays an element row of three plain cards.
    ui.applyBlock(editor, "feature-cards-row", "Feature cards",
      ui.grid([
        ui.featureCard("01", "Pick a service",
          "Read the description, then choose the quantity that fits your " +
          "campaign and budget.", { "min-height": "100%" }),
        ui.featureCard("02", "Place your order",
          "Paste the public link and confirm the details. Your order starts " +
          "right away.", { "min-height": "100%" }),
        ui.featureCard("03", "Follow the results",
          "Watch progress on your Orders page and ask support if anything " +
          "looks off.", { "min-height": "100%" })
      ], {
        "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 240px), 1fr))",
        "align-items": "stretch"
      }), { family: "features" });

    // Services grid: six category cards plus a friendly next step.
    ui.applyBlock(editor, "template-services-grid", "Services grid",
      ui.featureGrid({
        label: "Services grid",
        eyebrow: "Services",
        title: "Pick the right service for each goal",
        description: "From followers to views to engagement, every service " +
          "lists its speed, quantity and price before you order.",
        minWidth: "280",
        items: [
          {
            icon: "IG",
            title: "Instagram growth",
            text: "Followers, likes, reel views and story views for profiles " +
              "and single posts."
          },
          {
            icon: "TT",
            title: "TikTok momentum",
            text: "Video views, likes and shares that help new clips find the " +
              "right audience."
          },
          {
            icon: "YT",
            title: "YouTube presence",
            text: "Views, watch time and subscribers for short videos and " +
              "long-form uploads."
          },
          {
            icon: "TG",
            title: "Telegram reach",
            text: "Channel members and post views for groups, channels and " +
              "launch announcements."
          },
          {
            icon: "FB",
            title: "Facebook activity",
            text: "Page likes, post reactions and video views for local shops " +
              "and businesses."
          },
          {
            icon: "X",
            title: "X visibility",
            text: "Followers, reposts and post views for fast-moving " +
              "conversations and launches."
          }
        ],
        action: ui.row([
          ui.btn("Browse the full catalogue", "/services", "primary"),
          ui.arrowLink("New here? Read the guide", "/blog")
        ], { gap: "12px", "margin-top": "2px", "justify-content": "center" })
      }), { family: "cards" });

    // FAQ cards: a scannable grid of questions, distinct from the split FAQ.
    ui.applyBlock(editor, "template-faq-section", "FAQ cards",
      ui.section({
        label: "FAQ cards",
        tone: "plain",
        eyebrow: "Help centre",
        title: "Common questions",
        description: "Short answers to what customers ask most often. Open a " +
          "ticket when you need a closer look at an order.",
        children: [
          ui.grid([
            qaCard("How do I place an order?",
              "Choose a service, read the description, then paste your link " +
              "and quantity in the order form. Your order appears on the " +
              "Orders page right away."),
            qaCard("Where can I see my order status?",
              "Open the Orders page. Each order shows its current stage, " +
              "delivery progress and the service you chose."),
            qaCard("How long does delivery take?",
              "Most services start within minutes. The service description " +
              "shows the usual delivery speed before you order."),
            qaCard("What is a refill?",
              "If an order drops sooner than expected, a service with refill " +
              "protection lets you request the same delivery again."),
            qaCard("Are the services safe for my account?",
              "All of our services are tested with real accounts. We never " +
              "ask for your password, only the public link."),
            qaCard("How do I add funds?",
              "Open the Add funds page, choose a payment method and follow " +
              "the steps shown. Your balance updates once payment is " +
              "confirmed.")
          ], {
            "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 280px), 1fr))",
            "align-items": "stretch"
          }),
          ui.row([
            ui.arrowLink("Browse all questions", "/faq"),
            ui.btn("Ask support", "/tickets", "ghost")
          ], { gap: "12px" })
        ]
      }), { family: "faq" });

    // Pricing table: keeps the h2 e2e contract and the familiar id.
    ui.applyBlock(editor, "template-pricing-table", "Pricing plans",
      ui.pricing({
        label: "Pricing Table",
        eyebrow: "Pricing",
        title: "Compare your options",
        description: "Three clear ways to work with us. Pick the plan that " +
          "matches your volume, then change it whenever you need to.",
        plans: [
          {
            name: "Starter",
            price: "$29",
            period: "per month",
            badge: "Beginner",
            features: [
              "One campaign at a time",
              "Standard delivery speed",
              "Order tracking in your account",
              "Help centre access"
            ],
            ctaLabel: "Get started",
            ctaHref: "/services"
          },
          {
            name: "Growth",
            price: "$79",
            period: "per month",
            badge: "Popular",
            featured: true,
            features: [
              "Up to five campaigns",
              "Faster delivery options",
              "Refill protection on eligible services",
              "Priority support replies",
              "Monthly performance summary"
            ],
            ctaLabel: "Choose this plan",
            ctaHref: "/services"
          },
          {
            name: "Scale",
            price: "$149",
            period: "per month",
            badge: "For teams",
            features: [
              "Unlimited campaign slots",
              "Bulk orders and scheduling",
              "Child panel and API access",
              "Dedicated support channel"
            ],
            ctaLabel: "Talk to us",
            ctaHref: "/tickets"
          }
        ],
        note: "Example prices only. Edit the plans to match your own offers " +
          "before publishing."
      }), { family: "pricing" });

    // Contact template: no form components are allowed, so this becomes a
    // clear contact-options section that works on any page.
    ui.applyBlock(editor, "template-contact-section", "Contact form layout",
      addNote(ui.section({
      label: "Contact options",
      tone: "plain",
      eyebrow: "Contact us",
      title: "How can we help today?",
      description: "Choose the path that matches your question. Most answers " +
        "are one click away, and a ticket reaches a real person.",
      children: [
        ui.grid([
          ui.card([
            ui.iconTile("\u2709", "accent", 40),
            ui.heading("Send a support ticket", {
              "font-size": "17px",
              "letter-spacing": "-0.02em",
              "line-height": "1.32"
            }, "h3"),
            ui.para("Best for order or payment questions. Include the order ID " +
              "so we can check the details straight away.", {
              "font-size": "13.5px",
              "line-height": "1.62",
              color: T.muted
            }),
            ui.arrowLink("Open a ticket", "/tickets")
          ], { "min-height": "100%" }),
          ui.card([
            ui.iconTile("?", "soft", 40),
            ui.heading("Read the help centre", {
              "font-size": "17px",
              "letter-spacing": "-0.02em",
              "line-height": "1.32"
            }, "h3"),
            ui.para("Short answers about ordering, delivery, refills and " +
              "balance, all written in plain language.", {
              "font-size": "13.5px",
              "line-height": "1.62",
              color: T.muted
            }),
            ui.arrowLink("Browse help topics", "/faq")
          ], { "min-height": "100%" }),
          ui.card([
            ui.iconTile("\u260E", "soft", 40),
            ui.heading("Check your order first", {
              "font-size": "17px",
              "letter-spacing": "-0.02em",
              "line-height": "1.32"
            }, "h3"),
            ui.para("The Orders page shows live status for every order, so the " +
              "answer may already be there.", {
              "font-size": "13.5px",
              "line-height": "1.62",
              color: T.muted
            }),
            ui.arrowLink("Go to my orders", "/orders")
          ], { "min-height": "100%" })
        ], {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 260px), 1fr))",
          "align-items": "stretch"
        })
      ]
      }), "Replace these options with your own contact details, email " +
        "address or chat link before publishing."), { family: "contact" });

    // Stats banner: four readable number cards on the dark palette.
    ui.applyBlock(editor, "template-stats-banner", "Number cards",
      ui.metrics({
        label: "Number cards",
        eyebrow: "Track record",
        title: "Numbers that matter to customers",
        description: "A quick look at the service. These example figures are " +
          "easiest to trust when you replace them with your own.",
        items: [
          { value: "12,480", label: "Orders delivered" },
          { value: "4.9/5", label: "Average review score" },
          { value: "98.6%", label: "Delivered without issues" },
          { value: "2h", label: "Typical first reply" }
        ],
        action: ui.arrowLink("Read customer reviews", "/faq")
      }), { family: "stats" });

    // Article layout: a writing-ready article starter for the blog.
    ui.applyBlock(editor, "template-blog-page", "Article layout",
      ui.section({
        label: "Article layout",
        tone: "plain",
        eyebrow: "From the blog",
        title: "Your article title goes here",
        description: "Start with a short introduction that tells readers what " +
          "they will learn and why it matters.",
        children: [
          ui.stack([
            ui.para("Replace this paragraph with your own introduction. Keep " +
              "each paragraph focused on one idea and give readers practical " +
              "details they can use today.", {
              "font-size": "17px",
              "line-height": "1.75",
              color: T.muted,
              "max-width": "720px"
            }),
            ui.heading("Start with the essentials", {
              "font-size": "22px",
              "letter-spacing": "-0.02em",
              "line-height": "1.3"
            }, "h3"),
            ui.para("Explain the first step in plain language. Add a link, a " +
              "number or a small example so the advice feels real.", {
              "font-size": "16px",
              "line-height": "1.75",
              color: T.muted,
              "max-width": "720px"
            })
          ], { "max-width": "760px", gap: "14px" }),
          ui.card([
            ui.row([
              ui.iconTile("\u2713", "accent", 34),
              ui.txt("strong", "Key takeaway", {
                "font-size": "15px",
                "font-weight": "750"
              })
            ], { gap: "11px" }),
            ui.para("Finish with one clear action or takeaway. Readers remember " +
              "a single next step better than a long summary.", {
              "font-size": "14.5px",
              "line-height": "1.65",
              color: T.muted
            })
          ], { "max-width": "760px" })
        ]
      }), { family: "article" });

    // Announcement banner: stays a compact strip, never a hero.
    ui.applyBlock(editor, "announcement-banner", "Announcement",
      ui.node("div", {
        display: "flex",
        "flex-wrap": "wrap",
        "align-items": "center",
        "justify-content": "space-between",
        gap: "14px",
        padding: "clamp(16px, 2.4vw, 22px)",
        margin: "14px 0",
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "border-left": "3px solid " + T.accent,
        "box-shadow": T.shadowSoft,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        ui.row([
          ui.iconTile("\u2726", "accent", 34),
          ui.stack([
            ui.txt("strong", "New services and faster delivery", {
              "font-size": "15px",
              "font-weight": "750",
              "line-height": "1.35"
            }),
            ui.txt("span", "Fresh high-speed options are now live in the " +
              "catalogue. Add funds and try them today.", {
              "font-size": "12.5px",
              "line-height": "1.5",
              color: T.muted
            })
          ], { gap: "2px" })
        ], { gap: "12px", "flex": "1 1 300px" }),
        ui.row([
          ui.arrowLink("See what is new", "/services")
        ], { gap: "10px", "flex": "0 1 auto" })
      ]), { family: "announcement" });

    // Account help: welcome returning customers beside the login form.
    ui.applyBlock(editor, "section-account-help", "Account help",
      ui.authPanel({
        label: "Account help",
        eyebrow: "Welcome back",
        title: "Sign in and pick up where you left off",
        bullets: [
          {
            title: "New to the panel?",
            text: "Create an account to order services, track progress and " +
              "keep your balance in one place."
          },
          {
            title: "Forgot your password?",
            text: "Use the reset option on the sign-in form. A fresh link is " +
              "sent to your account email."
          },
          {
            title: "Keep your login private",
            text: "We never ask for your password by email or ticket. Only " +
              "enter it on the sign-in form."
          }
        ],
        linkLabel: "Go to the sign-in form"
      }), { family: "split-tinted" });

    // Signup introduction: benefits plus a dashboard preview.
    ui.applyBlock(editor, "section-signup-intro", "Signup introduction",
      ui.mediaChecklist({
        label: "Signup introduction",
        tone: "band",
        eyebrow: "Create your account",
        title: "One account. Every order in one place.",
        description: "Signing up takes a minute. After that, ordering, " +
          "tracking and support all live behind the same login.",
        items: [
          {
            title: "Browse before you order",
            text: "Read service descriptions and compare prices without " +
              "placing anything."
          },
          {
            title: "Track every order",
            text: "Follow progress and refills from one clear list."
          },
          {
            title: "Keep help close",
            text: "Open a ticket from your account and see the reply where you " +
              "need it."
          }
        ],
        action: ui.arrowLink("Create your account", "#"),
        mockup: "dashboard"
      }), { family: "split-tinted" });

    // Account security tips: four habits that protect an account.
    ui.applyBlock(editor, "section-account-security", "Account security tips",
      ui.featureGrid({
        label: "Account security tips",
        eyebrow: "Account safety",
        title: "Keep your account safe",
        description: "A few small habits protect your balance, your orders " +
          "and your personal details.",
        minWidth: "215",
        items: [
          {
            icon: "01",
            title: "Use a unique password",
            text: "Pick a password you do not use on other sites, and change " +
              "it if you ever share a device."
          },
          {
            icon: "02",
            title: "Never share your code",
            text: "Support will never ask for your password or one-time code. " +
              "Treat those as private."
          },
          {
            icon: "03",
            title: "Check the address",
            text: "Only sign in from the official panel link. Bookmark it so " +
              "you never land on a copy."
          },
          {
            icon: "04",
            title: "Sign out on shared devices",
            text: "If you use a library or work computer, sign out when you " +
              "are finished."
          }
        ]
      }), { family: "cards" });

    // Service discovery: a short pre-order checklist.
    ui.applyBlock(editor, "section-service-benefits", "Service discovery",
      ui.checklist({
        label: "Service discovery",
        eyebrow: "Before you order",
        title: "Choose the right service the first time",
        description: "A quick check keeps your order on track and your budget " +
          "working harder.",
        items: [
          {
            title: "Read the description",
            text: "Each service lists what it does, the minimum order and the " +
              "delivery speed."
          },
          {
            title: "Match the link",
            text: "Use exactly the public link the service asks for: a profile, " +
              "a post or a reel."
          },
          {
            title: "Check the quantity",
            text: "Order in the allowed steps and keep some room for natural " +
              "growth."
          },
          {
            title: "Plan for delivery",
            text: "Fast delivery is not always best for a new account. Read " +
              "the service notes."
          },
          {
            title: "Start with a small test",
            text: "A small first order shows you the delivery speed before you " +
              "commit a bigger budget."
          },
          {
            title: "Keep the order ID",
            text: "If something looks off, the order ID helps support find the " +
              "order straight away."
          }
        ],
        action: ui.arrowLink("Browse services", "/services")
      }), { family: "cards" });

    // Help centre introduction: a band that points to tickets and the FAQ.
    ui.applyBlock(editor, "section-help-intro", "Help centre introduction",
      ui.section({
        label: "Help centre introduction",
        tone: "band",
        eyebrow: "Help centre",
        title: "Answers for your next step",
        description: "Start with the most common questions, or open a ticket " +
          "and tell us what happened. A clear message gets the fastest reply.",
        actions: [
          ui.btn("Open a support ticket", "/tickets", "primary"),
          ui.arrowLink("Read the FAQ", "/faq")
        ]
      }), { family: "split" });

    // Terms introduction: what the document covers, in three cards.
    ui.applyBlock(editor, "section-terms-intro", "Terms introduction",
      ui.featureGrid({
        label: "Terms introduction",
        tone: "band",
        eyebrow: "Before you begin",
        title: "Know what to expect",
        description: "These terms explain how the panel works, what you can " +
          "order and how payments and refills are handled.",
        headerAlign: "left",
        minWidth: "260",
        items: [
          {
            icon: "01",
            title: "Using the panel",
            text: "What you can do with your account and what we ask of you as " +
              "a customer."
          },
          {
            icon: "02",
            title: "Orders and delivery",
            text: "How ordering works, what delivery speed means and what to do " +
              "if something changes."
          },
          {
            icon: "03",
            title: "Payments and refunds",
            text: "How funds are added, when refills apply and how refunds are " +
              "handled."
          }
        ],
        action: ui.arrowLink("Read the full terms below", "#")
      }), { family: "split" });

    // News introduction: the top of the blog page.
    ui.applyBlock(editor, "section-news-intro", "News introduction",
      ui.section({
        label: "News introduction",
        tone: "hero",
        gap: "clamp(18px, 2.6vw, 28px)",
        eyebrow: "From the panel",
        title: "Updates, guides and useful ideas",
        description: "New services, practical campaign tips and notes from the " +
          "team, published here first.",
        actions: [
          ui.btn("Read the latest guides", "/blog", "primary"),
          ui.arrowLink("Subscribe to updates", "#newsletter")
        ],
        children: [
          ui.row([
            ui.pill("Service updates", "soft"),
            ui.pill("Growth guides", "soft"),
            ui.pill("Platform notices", "soft")
          ], { gap: "8px", "margin-top": "2px" })
        ]
      }), { family: "banner" });

    // Article callout: dark band at the end of a post (not accent, so it can
    // sit beside the accent CTA band).
    ui.applyBlock(editor, "section-article-callout", "Article callout",
      ui.ctaBand({
        label: "Article callout",
        tone: "band",
        eyebrow: "Next step",
        title: "Put what you learned into practice",
        description: "Browse the catalogue, read the service notes and place " +
          "your first order whenever you are ready.",
        buttonLabel: "Explore services",
        buttonHref: "/services",
        linkLabel: "Read another guide",
        linkHref: "/blog"
      }), { family: "compact" });

    // Footer support strip: one helpful row at the bottom of every page.
    ui.applyBlock(editor, "section-footer-help", "Footer support strip",
      ui.footerBar({
        label: "Footer support strip",
        title: "Need a hand?",
        text: "Browse the help centre or open a ticket. We usually reply " +
          "within a few hours.",
        actions: [
          ui.arrowLink("Help centre", "/faq"),
          ui.btn("Open a ticket", "/tickets", "primary")
        ]
      }), { family: "compact" });

    // Platform showcase: the networks the panel covers, in one strip.
    ui.applyBlock(editor, "section-platform-showcase", "Platform coverage showcase",
      ui.logoStrip({
        label: "Platform coverage showcase",
        eyebrow: "Platforms",
        title: "Campaigns across every major platform",
        description: "Services for the networks your customers use most, all " +
          "ordered from one catalogue.",
        items: [
          { glyph: "IG", name: "Instagram", meta: "Followers, likes, views" },
          { glyph: "TT", name: "TikTok", meta: "Views, likes, shares" },
          { glyph: "YT", name: "YouTube", meta: "Views, watch time" },
          { glyph: "TG", name: "Telegram", meta: "Members, post views" },
          { glyph: "FB", name: "Facebook", meta: "Page likes, reactions" }
        ]
      }), { family: "cards" });

    // Service guarantees: four promises customers can actually check.
    ui.applyBlock(editor, "section-trust-guarantees", "Service guarantees",
      ui.featureGrid({
        label: "Service guarantees",
        eyebrow: "Why customers stay",
        title: "Protected from order to delivery",
        description: "We keep the process simple and the promises small " +
          "enough to actually keep.",
        minWidth: "215",
        items: [
          {
            icon: "\u21BB",
            title: "Refill protection",
            text: "If an eligible order drops early, request a refill from the " +
              "order page."
          },
          {
            icon: "\u2713",
            title: "Clear pricing",
            text: "The price and quantity are shown before you order, with no " +
              "surprise charges."
          },
          {
            icon: "\u2726",
            title: "Private details",
            text: "We only ask for the public link. Your password is never " +
              "needed."
          },
          {
            icon: "\u2192",
            title: "Replies from people",
            text: "Support tickets are answered by the team, not left to an " +
              "automated bot."
          }
        ]
      }), { family: "cards" });

    // Support channels: three ways to get help, with a clear action.
    ui.applyBlock(editor, "section-support-channels", "Support channels & SLA",
      ui.section({
        label: "Support channels",
        tone: "plain",
        eyebrow: "Support",
        title: "How to get the fastest answer",
        description: "Pick the channel that matches your question. The more " +
          "detail you include, the quicker the reply.",
        children: [
          ui.grid([
            ui.numberRow("01", "Open a support ticket",
              "Best for order or payment issues. Include the order ID and what " +
              "you expected to happen."),
            ui.numberRow("02", "Search the help centre",
              "Quick answers about ordering, delivery, refills, balance and " +
              "account settings."),
            ui.numberRow("03", "Reply in the same ticket",
              "Keep the conversation in one place so the team can see the full " +
              "history.")
          ], {
            "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 260px), 1fr))"
          }),
          ui.row([
            ui.btn("Open a support ticket", "/tickets", "primary"),
            ui.arrowLink("Visit the help centre", "/faq")
          ], { gap: "12px" })
        ]
      }), { family: "cards" });

    // Header promo: a compact accent strip for the top of the site.
    ui.applyBlock(editor, "section-header-promo", "Top promo strip",
      ui.section({
        label: "Top promo strip",
        tone: "accent",
        padding: "clamp(12px, 1.8vw, 18px)",
        gap: "0",
        children: [
          ui.node("div", {
            display: "flex",
            "flex-wrap": "wrap",
            gap: "12px",
            "align-items": "center",
            "justify-content": "space-between",
            "min-width": "0"
          }, [
            ui.iconTile("\u2726", "dark", 30, {
              "border-radius": "9px",
              "font-size": "13px"
            }),
            ui.txt("span", "Instant top-ups are live: add funds and start " +
              "your order in minutes.", {
              "font-size": "13.5px",
              "font-weight": "700",
              "line-height": "1.45",
              color: T.accentInk,
              "flex": "1 1 220px",
              "min-width": "0"
            }),
            ui.arrowLink("Learn more", "/addfunds", {
              color: T.accentInk,
              "opacity": "0.85",
              "flex": "0 1 auto"
            })
          ])
        ]
      }), { family: "compact" });

    // Multi-column footer links: a light navigation strip with the legal line.
    ui.applyBlock(editor, "section-footer-links", "Multi-column footer",
      ui.section({
        label: "Footer links",
        tone: "band",
        padding: "clamp(18px, 2.8vw, 28px)",
        gap: "14px",
        children: [
          ui.node("div", {
            display: "flex",
            "flex-wrap": "wrap",
            gap: "clamp(12px, 2.4vw, 24px)",
            "align-items": "center",
            "justify-content": "space-between",
            "min-width": "0"
          }, [
            ui.row([
              ui.iconTile("RP", "accent", 34),
              ui.txt("strong", "RoyalPanel", {
                "font-size": "15.5px",
                "font-weight": "800",
                "letter-spacing": "-0.02em"
              })
            ], { gap: "10px" }),
            ui.node("div", {
              display: "flex",
              "flex-wrap": "wrap",
              gap: "4px 18px",
              "min-width": "0"
            }, [
              miniLink("All services", "/services"),
              miniLink("Orders", "/orders"),
              miniLink("Add funds", "/addfunds"),
              miniLink("Help centre", "/faq"),
              miniLink("API", "/api"),
              miniLink("Terms", "/terms"),
              miniLink("Privacy", "/privacy")
            ])
          ]),
          ui.node("div", {
            height: "1px",
            "background-color": "rgba(255, 255, 255, 0.10)"
          }),
          ui.txt("span", "\u00A9 " + new Date().getFullYear() +
            " RoyalPanel. All rights reserved.", {
            "font-size": "11.5px",
            "color": T.muted
          })
        ]
      }), { family: "cards" });

    // Reseller benefits: why agencies move their volume here.
    ui.applyBlock(editor, "section-reseller-benefits", "Reseller & agency perks",
      ui.benefitsList({
        label: "Reseller benefits",
        eyebrow: "For resellers and agencies",
        title: "Scale your agency on our infrastructure",
        description: "Wholesale prices, your own child panel and an API for " +
          "automation, without building a platform from scratch.",
        items: [
          {
            title: "Wholesale pricing",
            text: "Order at reseller rates and set your own prices for your " +
              "customers."
          },
          {
            title: "Your own child panel",
            text: "Give clients a branded ordering page while we handle " +
              "delivery behind the scenes."
          },
          {
            title: "API and automation",
            text: "Connect your tools, place bulk orders and read order status " +
              "automatically."
          },
          {
            title: "Priority support",
            text: "A direct line to the team for order issues and account " +
              "questions."
          }
        ],
        aside: {
          title: "Ready to grow?",
          text: "Child panel plans include setup help and a walkthrough for " +
            "your first orders."
        },
        action: ui.arrowLink("See child panel options", "/child-panels")
      }), { family: "split-tinted" });

    // Payment methods: the ways customers can top up their balance.
    ui.applyBlock(editor, "section-payment-methods", "Accepted payment methods",
      addNote(ui.section({
      label: "Accepted payment methods",
      tone: "plain",
      eyebrow: "Add funds",
      title: "Top up in the way that suits you",
      description: "Choose a payment method, follow the steps and use your " +
        "balance on any service in the catalogue.",
      children: [
        ui.grid([
          methodCard("$", "Card payments",
            "Visa and Mastercard top-ups, confirmed in a couple of minutes.", "Instant"),
          methodCard("B", "Crypto",
            "Bitcoin and USDT, with the exact amount shown at checkout.", "Instant"),
          methodCard("\u21C4", "Bank transfer",
            "Local transfer options with clear instructions for your country.", "Manual"),
          methodCard("\u2726", "Vouchers",
            "Redeem a coupon or gift code straight into your balance.", "Instant")
        ]),
        ui.row([
          ui.btn("Add funds now", "/addfunds", "primary"),
          ui.arrowLink("Read payment help", "/faq")
        ], { gap: "12px" })
      ]
      }), "Only keep the payment methods you really support and remove the " +
        "rest before publishing."), { family: "split" });

    // Reseller guide: four setup steps for a child panel.
    ui.applyBlock(editor, "section-reseller-guide", "Reseller introduction",
      ui.guide({
        label: "Reseller guide",
        variant: "timeline",
        eyebrow: "Child panel setup",
        title: "Plan your own panel in four steps",
        description: "A clear path from choosing a plan to welcoming your " +
          "first customers.",
        items: [
          {
            title: "Choose your panel plan",
            text: "Compare the packages and pick the size that matches your " +
              "expected order volume."
          },
          {
            title: "Prepare your brand",
            text: "Have your panel name, logo and support email ready before " +
              "setup begins."
          },
          {
            title: "Connect payments and balance",
            text: "Add a payment method and decide how you will top up the " +
              "panel balance."
          },
          {
            title: "Launch and invite customers",
            text: "Share your panel link, set your prices and place a test " +
              "order before going live."
          }
        ],
        action: ui.row([
          ui.btn("See child panel options", "/child-panels", "primary"),
          ui.arrowLink("Ask a question", "/tickets")
        ], { gap: "12px" })
      }), { family: "split-tinted" });
  });
})();
