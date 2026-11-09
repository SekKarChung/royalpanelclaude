/**
 * Design pack B - account, ordering, support and developer ready-made
 * sections. See BUILDER_V7_SECTION_LIBRARY_SPEC.md.
 *
 * Each installer receives (editor, ui) where ui is
 * window.ThemeBuilderDesignCore. Use ui.applyBlock(...) for both overrides of
 * existing block ids and new ids.
 *
 * Copy rules: plain language for non-technical panel owners, no jargon beyond
 * the panel's own terms (order, balance, ticket, API, child panel). Colours
 * resolve from the shared design tokens only.
 */
(function () {
  "use strict";

  var core = window.ThemeBuilderDesignCore;
  if (!core) return;

  core.register(function (editor, ui) {
    var T = ui.T;

    function add(id, label, content, family) {
      ui.applyBlock(editor, id, label, content, { family: family });
    }

    // One cell of the compact dashboard metric ribbon. The core `metrics`
    // composer owns the full section variant; the dashboard layouts below need
    // the same readable cell inside a larger composition.
    function metricCell(value, label) {
      return ui.node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "5px",
        padding: "clamp(14px, 2vw, 20px)",
        "background-color": T.surface,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        ui.txt("strong", value, {
          "font-size": "clamp(19px, 2.3vw, 26px)",
          "font-weight": "800",
          "letter-spacing": "-0.03em",
          "line-height": "1.1",
          color: T.ink
        }),
        ui.txt("span", label, {
          "font-size": "12px",
          "font-weight": "600",
          "line-height": "1.4",
          color: T.muted
        })
      ]);
    }

    // One row of the static "recent activity" list in the dashboard layout.
    function activityRow(title, meta, live) {
      return ui.node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "4px",
        padding: "10px 0",
        "border-top": "1px solid " + T.border,
        "min-width": "0"
      }, [
        ui.row([
          ui.dot(live
            ? null
            : { "background-color": T.muted }),
          ui.txt("span", title, {
            "font-size": "13.5px",
            "font-weight": "650",
            "line-height": "1.4"
          })
        ], { gap: "9px" }),
        ui.txt("span", meta, {
          "font-size": "11.5px",
          "line-height": "1.5",
          "color": T.muted,
          "padding-left": "17px"
        })
      ]);
    }

    // Card shell for a live dashboard widget. The `type` and
    // `data-gjs-type` pair keeps the existing dynamic component, so the real
    // balance and order counts still render at publish time; the placeholder
    // children only keep the editor canvas and library preview readable.
    function liveStatCard(type, label, placeholder, hint) {
      return {
        tagName: "div",
        type: type,
        attributes: { "data-gjs-type": type },
        style: {
          display: "flex",
          "flex-direction": "column",
          gap: "6px",
          padding: "clamp(16px, 2.4vw, 22px)",
          "border-radius": T.radiusSm,
          "background-color": T.surface,
          "background-image": T.lift,
          border: "1px solid " + T.border,
          "box-shadow": T.shadowSoft,
          "min-width": "0",
          "box-sizing": "border-box"
        },
        components: [
          ui.txt("span", label, {
            "font-size": "10.5px",
            "font-weight": "750",
            "letter-spacing": "0.08em",
            "text-transform": "uppercase",
            "line-height": "1.3",
            color: T.muted
          }),
          ui.txt("strong", placeholder, {
            "font-size": "clamp(22px, 2.6vw, 30px)",
            "font-weight": "800",
            "letter-spacing": "-0.03em",
            "line-height": "1.1",
            color: T.ink
          }),
          ui.txt("span", hint, {
            "font-size": "12px",
            "line-height": "1.45",
            color: T.muted
          })
        ]
      };
    }

    // ============================================================
    // New ready-made sections - account, ordering, support, developer
    // ============================================================

    // Account welcome (dashboard).
    add("section-welcome-panel", "Account welcome", ui.welcomePanel({
      label: "Account welcome",
      eyebrow: "Your account",
      title: "Welcome back. Your dashboard is ready.",
      description: "Your balance, latest orders and open support requests live in one place. Start a new order or check how everything is going below.",
      primaryLabel: "Start a new order",
      primaryHref: "/neworder",
      secondaryLabel: "View my orders",
      secondaryHref: "/orders",
      chips: [
        { label: "Balance $842.10" },
        { label: "3 orders in progress" },
        { label: "2 open tickets" }
      ],
      aside: ui.node("div", {
        width: "100%",
        "min-width": "0"
      }, [
        ui.mockup("orders")
      ])
    }), "hero");

    // Quick actions (dashboard, orders, addfunds, tickets, api).
    add("section-quick-actions", "Quick actions", ui.actionGrid({
      label: "Quick actions",
      eyebrow: "Quick actions",
      title: "What would you like to do today?",
      description: "Jump straight to the task you need. Each card opens the matching page in your account.",
      items: [
        {
          icon: "+",
          title: "Place a new order",
          text: "Pick a service, paste your public link and choose the quantity.",
          linkLabel: "New order",
          href: "/neworder"
        },
        {
          icon: "$",
          title: "Add funds",
          text: "Top up your balance so your next campaign can start right away.",
          linkLabel: "Add funds",
          href: "/addfunds"
        },
        {
          icon: "\u2261",
          title: "Track your orders",
          text: "See the status, delivery progress and notes for every order.",
          linkLabel: "View orders",
          href: "/orders"
        },
        {
          icon: "?",
          title: "Get support",
          text: "Open a ticket and our team will reply as soon as possible.",
          linkLabel: "Open a ticket",
          href: "/tickets"
        }
      ]
    }), "dashboard");

    // Order timeline (neworder, massorder, subscriptions, dripfeeds).
    add("section-order-timeline", "Order timeline", ui.guide({
      label: "Order timeline",
      eyebrow: "Order timeline",
      title: "Follow your order from start to finish",
      description: "Every order moves through the same four steps. You can check the current step on your Orders page at any time.",
      variant: "timeline",
      items: [
        {
          title: "Choose a service",
          text: "Compare delivery speed, quality and price, then select the service that fits your goal."
        },
        {
          title: "Confirm the details",
          text: "Paste the public link, set the quantity and check the total price before you submit."
        },
        {
          title: "Delivery starts",
          text: "Most orders begin within minutes. The status on your Orders page always shows the latest progress."
        },
        {
          title: "Check the result",
          text: "When the order completes, review the delivery. If something looks short, open a ticket with the order ID."
        }
      ],
      action: ui.arrowLink("Open my orders", "/orders")
    }), "dashboard");

    // Mass order format (massorder, neworder).
    add("section-order-format", "Mass order format", ui.formatCard({
      label: "Mass order format",
      eyebrow: "Mass orders",
      title: "Add several orders in one go",
      description: "Paste one order per line using the format on the right. Leave a blank line between orders and double-check every service ID before submitting. One wrong ID is the most common reason a mass order fails.",
      cardTitle: "Mass order example",
      lines: [
        { marker: "1", text: "1234 | https://instagram.com/yourbrand | 5000" },
        { marker: "2", text: "1235 | https://tiktok.com/@yourbrand | 2500" },
        { marker: "3", text: "1236 | https://youtube.com/watch?v=example | 1000" },
        { marker: "4", text: "1237 | https://x.com/yourbrand | 750" }
      ],
      action: ui.arrowLink("Open the mass order page", "/massorder")
    }), "dashboard");

    // Order statuses (orders, completed-orders, refill, dashboard).
    add("section-status-legend", "Order statuses", ui.statusLegend({
      label: "Order statuses",
      eyebrow: "Order statuses",
      title: "What each order status means",
      description: "Statuses update on their own as your order moves forward. Refresh the page if you want the very latest view.",
      items: [
        {
          label: "Pending",
          text: "Your order is queued and has not started yet. This step usually clears quickly."
        },
        {
          label: "In progress",
          text: "Delivery has started. The remaining amount fills in as the order keeps running."
        },
        {
          label: "Completed",
          text: "Everything you ordered has been delivered. No action is needed from you."
        },
        {
          label: "Partial or cancelled",
          text: "Part of the order was delivered, or the order was stopped. Open a ticket if you need help."
        }
      ],
      note: "Refill requests show their own status once our team has reviewed them."
    }), "dashboard");

    // Payment steps (addfunds, transferfunds, kupon).
    add("section-payment-steps", "Payment steps", ui.paymentSteps({
      label: "Payment steps",
      eyebrow: "Add funds",
      title: "Add funds in three simple steps",
      description: "Choose an amount, pay with a method you trust, and your balance updates as soon as the payment is confirmed.",
      items: [
        {
          title: "Choose an amount",
          text: "Enter the amount you want to add and check the currency shown before you continue."
        },
        {
          title: "Pick a payment method",
          text: "Pay with a card, wallet, crypto or bank transfer - whichever is easiest for you."
        },
        {
          title: "Confirm and wait for credit",
          text: "Finish the payment on the provider page. Your balance updates once it is confirmed."
        }
      ],
      methodsTitle: "Popular payment methods",
      methods: [
        { glyph: "$", label: "Cards" },
        { glyph: "\u25C6", label: "Crypto" },
        { glyph: "W", label: "Wallets" },
        { glyph: "B", label: "Bank transfer" }
      ],
      action: ui.arrowLink("See payment options", "/addfunds")
    }), "dashboard");

    // Bonus promo (addfunds, kupon, dashboard).
    add("section-bonus-banner", "Bonus promo", ui.promoBanner({
      label: "Bonus promo",
      eyebrow: "Bonus promo",
      title: "Top up today and get a little extra",
      description: "Every top-up over $20 receives a 5% bonus credit automatically. Use the extra balance on any service you like.",
      buttonLabel: "Add funds now",
      buttonHref: "/addfunds"
    }), "hero");

    // Support response times (tickets, viewticket, faq).
    add("section-support-sla", "Support response times", ui.slaCards({
      label: "Support response times",
      eyebrow: "Support",
      title: "How quickly we reply",
      description: "We answer every ticket in the order it arrives. Clear details help our team solve your issue on the first reply.",
      items: [
        {
          icon: "24",
          meta: "24 hours",
          title: "General questions",
          text: "Account, ordering or service questions. Most tickets get a reply the same working day."
        },
        {
          icon: "!",
          meta: "1 working day",
          title: "Order problems",
          text: "Missing delivery or an unexpected status. Add your order ID so we can check the delivery log."
        },
        {
          icon: "$",
          meta: "2 working days",
          title: "Payment reviews",
          text: "Missing balance or a payment that did not confirm. Keep your transaction reference ready."
        }
      ],
      action: ui.arrowLink("Read the help centre", "/faq")
    }), "contact");

    // Before contacting support (tickets, viewticket).
    add("section-before-contact", "Before contacting support", ui.checklist({
      label: "Before contacting support",
      eyebrow: "Before you contact us",
      title: "Three quick checks that often solve it",
      description: "Many questions are answered faster with a look at your own account. If these checks do not help, open a ticket below.",
      items: [
        {
          title: "Read the order status",
          text: "Your Orders page shows the latest progress and any delivery note added by the service."
        },
        {
          title: "Check the service notes",
          text: "Minimum amounts, start times and refill rules are listed on the service and often explain what happened."
        },
        {
          title: "Have your details ready",
          text: "When you open a ticket, add the order ID or payment reference and a screenshot if you have one."
        }
      ],
      action: ui.row([
        ui.btn("Open a support ticket", "/tickets", "primary"),
        ui.arrowLink("Browse the FAQ", "/faq")
      ], { gap: "12px" })
    }), "contact");

    // Help topics (faq, tickets, viewticket).
    add("section-help-topics", "Help topics", ui.topicCards({
      label: "Help topics",
      eyebrow: "Help centre",
      title: "Find the right answer faster",
      description: "Browse the topic that matches your question. Each guide is short and written in plain language.",
      items: [
        {
          icon: "01",
          count: "6 articles",
          title: "Ordering help",
          text: "How to choose a service, place an order and follow delivery.",
          href: "/faq"
        },
        {
          icon: "02",
          count: "5 articles",
          title: "Balance and payments",
          text: "Adding funds, payment references and missing balances.",
          href: "/addfunds"
        },
        {
          icon: "03",
          count: "4 articles",
          title: "Account access",
          text: "Signing in, resetting a password and keeping your account safe.",
          href: "/faq"
        },
        {
          icon: "04",
          count: "3 articles",
          title: "API and child panels",
          text: "Connecting your store, managing API keys and reseller setup.",
          href: "/api"
        }
      ]
    }), "contact");

    // API quick start (api): three guide steps beside a real code sample.
    add("section-api-quickstart", "API quick start", ui.section({
      label: "API quick start",
      eyebrow: "Developer quick start",
      title: "Connect in three steps",
      description: "Create a key, send one small test request, then check the response before you go live.",
      children: [
        ui.node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 3.4vw, 34px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          ui.node("div", {
            flex: "1.1 1 340px",
            display: "flex",
            "flex-direction": "column",
            gap: "10px",
            "min-width": "0"
          }, [
            ui.numberRow("01", "Create an API key", "Your key lives on the API page of your account. Treat it like a password and never paste it into a ticket or a public page."),
            ui.numberRow("02", "Send a test request", "Start with a small quantity. Send the service ID, your public link and quantity to the order endpoint."),
            ui.numberRow("03", "Check the response", "A successful call returns an order ID. Use that ID to check the status later instead of sending the order twice.")
          ]),
          ui.node("div", {
            flex: "1 1 360px",
            display: "flex",
            "flex-direction": "column",
            gap: "10px",
            "min-width": "0"
          }, [
            ui.codeSample({
              title: "Example request",
              badge: "POST",
              lines: [
                "POST https://yourpanel.com/api/v2",
                "",
                "key: YOUR_API_KEY",
                "action: add",
                "service: 1234",
                "link: https://instagram.com/yourbrand",
                "quantity: 1000"
              ],
              note: "Replace the example values with your own key, service and link."
            }),
            ui.para("Every response is plain JSON. Check the error field before assuming an order was created.", {
              "font-size": "12.5px",
              "line-height": "1.6",
              color: T.muted
            })
          ])
        ])
      ]
    }), "developer");

    // API endpoint reference (api): five rows beside a request sample.
    add("section-api-endpoints", "API endpoint reference", ui.endpointRows({
      label: "API endpoint reference",
      eyebrow: "API reference",
      title: "The endpoints you will use most",
      description: "All requests go to the same API URL. Send your key with every call and read the JSON response.",
      sample: ui.codeSample({
        title: "Standard request",
        badge: "POST",
        lines: [
          "POST /api/v2",
          "key: YOUR_API_KEY",
          "action: balance"
        ],
        note: "Response: balance and currency"
      }),
      rows: [
        {
          method: "POST",
          path: "action=services",
          text: "List every active service with its price, minimum and maximum."
        },
        {
          method: "POST",
          path: "action=add",
          text: "Create a new order from a service, link and quantity."
        },
        {
          method: "POST",
          path: "action=status",
          text: "Check the current status of one or more orders."
        },
        {
          method: "POST",
          path: "action=balance",
          text: "Read your available balance and currency."
        },
        {
          method: "POST",
          path: "action=refill",
          text: "Request a refill for an order that is eligible for it."
        }
      ]
    }), "developer");

    // Commission tiers (affiliates).
    add("section-affiliate-tiers", "Commission tiers", ui.tierCards({
      label: "Commission tiers",
      eyebrow: "Affiliate programme",
      title: "Earn more as your referrals grow",
      description: "Every completed referral order adds commission to your balance. Move up a tier as your referred volume grows.",
      tiers: [
        {
          value: "10%",
          label: "Starter tier - up to 50 orders",
          keep: "$10 per $100 order",
          badge: "Starting point"
        },
        {
          value: "15%",
          label: "Growth tier - 51 to 200 orders",
          keep: "$15 per $100 order",
          badge: "Most popular",
          featured: true
        },
        {
          value: "20%",
          label: "Partner tier - 200+ orders",
          keep: "$20 per $100 order",
          badge: "High volume"
        }
      ],
      note: "Commission appears in your affiliate balance once the referred order completes."
    }), "services");

    // Referral invitation (affiliates, dashboard): value beside share card.
    add("section-referral-share", "Referral invitation", ui.section({
      label: "Referral invitation",
      tone: "band",
      eyebrow: "Invite and earn",
      title: "Share your link. Earn on every order.",
      description: "When someone joins with your link and places an order, a commission lands in your balance. Share it wherever your audience already follows you.",
      children: [
        ui.node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 3.4vw, 34px)",
          "align-items": "stretch",
          "min-width": "0"
        }, [
          ui.stack([
            ui.statCell("10%", "Commission on each completed order", {
              padding: "14px 18px"
            }),
            ui.statCell("$96.40", "Referral earnings so far", {
              padding: "14px 18px"
            }),
            ui.statCell("24", "People who joined with your link", {
              padding: "14px 18px"
            }),
            ui.para("Rewards are added automatically and there is no limit on how many people you can invite.", {
              "font-size": "13.5px",
              "line-height": "1.65",
              color: T.muted
            })
          ], { flex: "1 1 300px", gap: "10px" }),
          ui.card([
            ui.row([
              ui.pill("Your referral link", "soft"),
              ui.txt("span", "Ready to share", {
                "font-size": "11.5px",
                color: T.muted
              })
            ], { gap: "10px", "justify-content": "space-between" }),
            ui.node("div", {
              display: "flex",
              "align-items": "center",
              padding: "13px 16px",
              "border-radius": "12px",
              "background-color": T.dark,
              border: "1px solid rgba(255, 255, 255, 0.16)",
              "min-width": "0",
              "box-sizing": "border-box"
            }, [
              ui.txt("span", "yourpanel.com/ref/your-name", {
                "font-family": "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace",
                "font-size": "12.5px",
                "font-weight": "650",
                color: "rgba(255, 255, 255, 0.86)",
                "overflow-wrap": "anywhere"
              })
            ]),
            ui.txt("span", "Great places to share", {
              "font-size": "10.5px",
              "font-weight": "750",
              "letter-spacing": "0.08em",
              "text-transform": "uppercase",
              color: T.muted
            }),
            ui.row([
              ui.pill("Bio link", "soft"),
              ui.pill("Story mention", "soft"),
              ui.pill("Welcome message", "soft")
            ], { gap: "6px" }),
            ui.row([
              ui.btn("Open referral tools", "/affiliates", "primary"),
              ui.arrowLink("Referral terms", "/terms")
            ], { gap: "12px" }),
            ui.para("Paste this link in your bio, story or welcome message. Replace the example address with your own panel domain.", {
              "font-size": "12.5px",
              "line-height": "1.6",
              color: T.muted
            })
          ], { flex: "1.1 1 340px", gap: "12px" })
        ])
      ]
    }), "content");

    // Subscription benefits (subscriptions, dripfeeds).
    add("section-subscription-benefits", "Subscription benefits", ui.benefitsList({
      label: "Subscription benefits",
      eyebrow: "Subscriptions",
      title: "Set your order once and let it run",
      description: "Recurring orders keep your delivery steady without you remembering to reorder every time.",
      items: [
        {
          title: "Automatic repeat orders",
          text: "Choose how often the order should run and it is placed for you."
        },
        {
          title: "Steady delivery",
          text: "Keep your numbers growing without gaps between campaigns."
        },
        {
          title: "Full control",
          text: "Change the quantity, pause or cancel from your subscriptions page."
        },
        {
          title: "Clear history",
          text: "Every run appears as a normal order, so tracking stays simple."
        }
      ],
      aside: {
        title: "Good to know",
        text: "Your balance needs enough funds before each run. Top up a day early to avoid a missed delivery."
      },
      action: ui.arrowLink("View my subscriptions", "/subscriptions")
    }), "dashboard");

    // Child panel comparison (child-panels).
    add("section-reseller-compare", "Child panel comparison", ui.compareRows({
      label: "Child panel comparison",
      eyebrow: "Child panels",
      title: "What you get with your own panel",
      description: "Compare a branded child panel with staying on a shared reseller account.",
      columns: ["Own child panel", "Shared account"],
      rows: [
        {
          label: "Your own domain and brand",
          values: ["\u2713", "\u2014"]
        },
        {
          label: "Set your own prices",
          values: ["\u2713", "\u2713"]
        },
        {
          label: "Manage your own customers",
          values: ["\u2713", "\u2014"]
        },
        {
          label: "Setup effort",
          values: ["About 10 minutes", "None"]
        }
      ],
      note: "Switching later is possible. Contact support before changing your domain settings."
    }), "services");

    // Empty orders state (orders, completed-orders, tickets).
    add("section-empty-orders", "Empty orders state", ui.emptyState({
      label: "Empty orders state",
      glyph: "\u25CB",
      title: "Your order list is empty for now",
      description: "When you place your first order it will appear here with its live status, delivery progress and a link to the service you used.",
      actions: [
        ui.btn("Place your first order", "/neworder", "primary"),
        ui.btn("Browse services", "/services", "ghost")
      ]
    }), "dashboard");

    // Account highlights (dashboard, affiliates).
    add("section-account-highlights", "Account highlights", ui.highlights({
      label: "Account highlights",
      eyebrow: "Account highlights",
      title: "Your account at a glance",
      description: "A quick summary of your balance, spending and orders. The numbers update automatically as you order.",
      items: [
        { value: "$842.10", label: "Available balance" },
        { value: "$4,260", label: "Spent all time" },
        { value: "1,284", label: "Orders completed" },
        { value: "$96.40", label: "Referral earnings" }
      ],
      action: ui.arrowLink("See your full order history", "/orders")
    }), "stats");

    // ============================================================
    // Redesigned existing blocks (ids and catalog labels are kept)
    // ============================================================

    // Dashboard hero: welcome header, actions and the four live account
    // widgets (balance, spending, active orders, total orders).
    add("template-dashboard-hero", "Welcome & numbers", ui.section({
      label: "Dashboard Hero",
      tone: "hero",
      padding: "clamp(26px, 5vw, 54px)",
      gap: "clamp(20px, 3vw, 30px)",
      children: [
        ui.stack([
          ui.pill("Your dashboard", "accent"),
          ui.heading("Welcome back. Your account is ready.", {
            "font-size": "clamp(30px, 4.6vw, 50px)",
            "letter-spacing": "-0.035em",
            "line-height": "1.08",
            "max-width": "760px"
          }, "h1"),
          ui.sub("Your balance, live orders and support activity sit together here. Start a new order, top up your balance or check progress in a few taps.", {
            "font-size": "17px",
            "line-height": "1.7",
            "max-width": "640px"
          }),
          ui.row([
            ui.btn("Place a new order", "/neworder", "primary"),
            ui.btn("Add funds", "/addfunds", "ghost")
          ], { gap: "12px", "margin-top": "4px" })
        ], { gap: "14px", "max-width": "820px" }),
        ui.node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 200px), 1fr))",
          gap: "12px",
          "min-width": "0"
        }, [
          liveStatCard("balance-widget", "Your balance", "$0.00", "Available funds"),
          liveStatCard("total-spent-card", "Total spent", "$0.00", "All time"),
          liveStatCard("active-orders-card", "Active orders", "0", "In progress now"),
          liveStatCard("total-orders-card", "Total orders", "0", "All time")
        ])
      ]
    }), "hero");

    // Full dashboard layout (multi-part, fully static).
    add("full-dashboard-preset", "Dashboard layout", ui.section({
      label: "Dashboard layout",
      tone: "plain",
      children: [
        ui.stack([
          ui.pill("Dashboard", "accent"),
          ui.heading("Everything about your account on one page", {
            "font-size": "clamp(24px, 3.4vw, 36px)",
            "max-width": "820px"
          }, "h2"),
          ui.sub("Check your balance, follow live orders and see recent activity side by side. Start a new order or top up whenever you need to."),
          ui.row([
            ui.btn("Place a new order", "/neworder", "primary"),
            ui.btn("Add funds", "/addfunds", "ghost")
          ], { gap: "12px" })
        ], { gap: "12px" }),
        ui.node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 140px), 1fr))",
          gap: "1px",
          "border-radius": T.radiusSm,
          overflow: "hidden",
          border: "1px solid " + T.border,
          "background-color": "rgba(255, 255, 255, 0.05)",
          "min-width": "0"
        }, [
          metricCell("$842.10", "Available balance"),
          metricCell("$4,260", "Spent all time"),
          metricCell("1,284", "Orders completed"),
          metricCell("2", "Open tickets")
        ]),
        ui.node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(16px, 2.4vw, 22px)",
          "align-items": "stretch",
          "min-width": "0"
        }, [
          ui.card([
            ui.pill("Quick start", "soft"),
            ui.heading("Ready to launch your next order?", {
              "font-size": "18px",
              "line-height": "1.3"
            }, "h3"),
            ui.para("Pick a service, add a public link and set the quantity. The form shows the price before you submit.", {
              "font-size": "13.5px",
              "line-height": "1.65",
              color: T.muted
            }),
            ui.node("div", {
              display: "flex",
              "flex-direction": "column",
              gap: "2px",
              "margin-top": "4px",
              "min-width": "0"
            }, [
              ui.arrowLink("Place a new order", "/neworder"),
              ui.arrowLink("Add funds to your balance", "/addfunds"),
              ui.arrowLink("Manage subscriptions", "/subscriptions"),
              ui.arrowLink("Talk to support", "/tickets")
            ])
          ], { flex: "1 1 300px" }),
          ui.card([
            ui.row([
              ui.txt("strong", "Recent activity", {
                "font-size": "16px",
                "font-weight": "720"
              }),
              ui.pill("Live example", "soft", { "align-self": "center" })
            ], { gap: "10px", "justify-content": "space-between" }),
            ui.node("div", {
              display: "flex",
              "flex-direction": "column",
              "min-width": "0"
            }, [
              activityRow("#1042 \u00B7 Instagram followers", "In progress - 64% delivered", true),
              activityRow("#1041 \u00B7 TikTok views", "In progress - started 8 minutes ago", true),
              activityRow("#1039 \u00B7 YouTube subscribers", "Completed - delivered in full", false),
              activityRow("#1034 \u00B7 Refill request", "Waiting for our team to review", false)
            ]),
            ui.arrowLink("Open my order list", "/orders")
          ], { flex: "1.5 1 360px" })
        ]),
        ui.para("This is a static layout example. Your live dashboard fills in the real numbers for your own account.", {
          "font-size": "12px",
          "line-height": "1.6",
          color: T.muted
        })
      ]
    }), "dashboard");

    // Account numbers: a readable metric ribbon (the old preset rendered
    // invisible text on the dark palette).
    add("stats-row-preset", "Account numbers", ui.metrics({
      label: "Account numbers",
      variant: "ribbon",
      items: [
        { value: "$842.10", label: "Available balance" },
        { value: "$4,260", label: "Spent all time" },
        { value: "1,284", label: "Orders completed" },
        { value: "2", label: "Open tickets" }
      ]
    }), "stats");

    // Getting started.
    add("section-getting-started", "Getting started", ui.guide({
      label: "Getting started",
      eyebrow: "Getting started",
      title: "Your first three steps, made simple",
      description: "New to the panel? Follow these steps in order and you will have your first campaign running in minutes.",
      items: [
        {
          title: "Explore the services",
          text: "Compare what each service delivers, the minimum amount and how quickly it starts."
        },
        {
          title: "Add a little balance",
          text: "Top up with the payment method that suits you. Your balance is ready to use right away."
        },
        {
          title: "Place your first order",
          text: "Paste a public link, set the quantity and submit. Follow the progress on your Orders page."
        }
      ],
      action: ui.row([
        ui.btn("Place your first order", "/neworder", "primary"),
        ui.arrowLink("See all services", "/services")
      ], { gap: "12px" })
    }), "dashboard");

    // Order checklist (neworder, massorder).
    add("section-order-guide", "Order checklist", ui.checklist({
      label: "Order checklist",
      eyebrow: "Before you order",
      title: "A quick check before you order",
      description: "A few small details help your order start smoothly and avoid the most common delivery problems.",
      items: [
        {
          title: "Read the service notes",
          text: "Check the minimum, maximum and start time so you know exactly what to expect."
        },
        {
          title: "Use the right link",
          text: "Paste the exact public profile or post link the service asks for. Private links cannot be delivered."
        },
        {
          title: "Double-check the quantity",
          text: "Confirm the amount and the price shown on the order form before you submit."
        }
      ],
      action: ui.row([
        ui.btn("Go to the order form", "/neworder", "primary")
      ], { gap: "12px" })
    }), "dashboard");

    // Order status guide.
    add("section-order-status-guide", "Order status guide", ui.statusLegend({
      label: "Order status guide",
      eyebrow: "Order status guide",
      title: "Understand your order progress",
      description: "Every order in your list shows one of these statuses. It changes automatically as delivery moves forward.",
      items: [
        {
          label: "Waiting to start",
          text: "The order is queued. This step normally clears within the service start time."
        },
        {
          label: "In progress",
          text: "Delivery is running. The completed amount grows until the order is finished."
        },
        {
          label: "Completed",
          text: "The full amount has been delivered. You can review the result in your account."
        },
        {
          label: "Needs attention",
          text: "A partial delivery, cancellation or refill review. Open a ticket with the order ID."
        }
      ],
      note: "If a status has not changed for longer than the service start time, contact support with the order ID."
    }), "dashboard");

    // Payment guidance (addfunds, transferfunds).
    add("section-funds-guide", "Payment guidance", ui.benefitsList({
      label: "Payment guidance",
      eyebrow: "Payment guidance",
      title: "Add funds with confidence",
      description: "Payments are credited after the provider confirms them. These habits keep your top-ups quick and easy to trace.",
      items: [
        {
          title: "Choose the right method",
          text: "Use the payment method that is easiest for you. The fee and confirmation time are shown before you pay."
        },
        {
          title: "Check the amount",
          text: "Confirm the currency and amount before sending. Adding a little extra covers your next order too."
        },
        {
          title: "Keep the reference",
          text: "Save the transaction ID. It is the fastest way for support to find your payment."
        }
      ],
      aside: {
        title: "Did a payment not arrive?",
        text: "Most payments confirm within minutes. If it has been longer, send the reference and amount to support."
      },
      action: ui.arrowLink("Contact support about a payment", "/tickets")
    }), "dashboard");

    // Better support requests.
    add("section-support-guide", "Better support requests", ui.guide({
      label: "Better support requests",
      eyebrow: "Support",
      title: "Write a ticket that gets solved faster",
      description: "A clear message saves everyone time. These three details help our team find the answer on the first reply.",
      variant: "timeline",
      items: [
        {
          title: "Describe the issue clearly",
          text: "Say what happened and what you expected. One or two short sentences is enough."
        },
        {
          title: "Add the order or payment ID",
          text: "The reference lets support look at the exact order or payment without guessing."
        },
        {
          title: "Include a screenshot if you have one",
          text: "A picture of the error or order page helps more than a long description."
        }
      ],
      action: ui.arrowLink("Open a support ticket", "/tickets")
    }), "contact");

    // API getting started.
    add("section-api-guide", "API getting started", ui.guide({
      label: "API getting started",
      eyebrow: "API",
      title: "Get a safe integration running",
      description: "Start small, read the response and only then scale up. These habits avoid the usual first-integration mistakes.",
      items: [
        {
          title: "Read the documentation",
          text: "Check the API page for the request format, actions and error values before writing code."
        },
        {
          title: "Protect your key",
          text: "Keep your key on your server, never in a public page or a support message."
        },
        {
          title: "Test one request",
          text: "Create a small order first and confirm the response before sending larger orders."
        }
      ],
      action: ui.arrowLink("Study the API reference", "/api")
    }), "developer");

    // Referral steps.
    add("section-referral-guide", "Referral steps", ui.guide({
      label: "Referral steps",
      eyebrow: "Referrals",
      title: "Share your invitation in three steps",
      description: "Referrals are simple: share your link, let people join and earn commission when they order.",
      variant: "timeline",
      items: [
        {
          title: "Find your link",
          text: "Your personal referral link is on the Affiliates page. Every account gets its own link."
        },
        {
          title: "Share it where it fits",
          text: "Add it to your bio, a welcome message or a post - anywhere your audience is already active."
        },
        {
          title: "Track your earnings",
          text: "Commission appears in your referral balance after the referred order completes."
        }
      ],
      action: ui.arrowLink("Open referral tools", "/affiliates")
    }), "content");

    // Scheduled orders guide.
    add("section-subscription-guide", "Scheduled orders guide", ui.checklist({
      label: "Scheduled orders guide",
      eyebrow: "Subscriptions",
      title: "Plan a recurring order that runs itself",
      description: "Subscriptions repeat an order on a schedule. Check the details below so every run goes through smoothly.",
      items: [
        {
          title: "Check the schedule limits",
          text: "Read the interval, quantity and start rules shown for the service before saving."
        },
        {
          title: "Keep your balance ready",
          text: "Make sure your balance covers the next run at least a day before it starts."
        },
        {
          title: "Review the first run",
          text: "After the first order completes, check your subscriptions page and adjust the settings if needed."
        }
      ],
      action: ui.arrowLink("View my subscriptions", "/subscriptions")
    }), "dashboard");

    // Redeem coupon steps.
    add("section-coupon-guide", "Redeem coupon steps", ui.guide({
      label: "Redeem coupon steps",
      eyebrow: "Promo codes",
      title: "Apply a promo code in three steps",
      description: "Have a voucher or bonus code? Redeem it here and the credit lands in your balance.",
      items: [
        {
          title: "Enter the code exactly",
          text: "Paste the code without extra spaces. Most codes are case-sensitive."
        },
        {
          title: "Redeem and check the credit",
          text: "Submit the code and confirm the bonus amount appears in your balance."
        },
        {
          title: "Spend it on any service",
          text: "Bonus balance works exactly like regular balance on your next order."
        }
      ],
      action: ui.arrowLink("Redeem a promo code", "/kupon")
    }), "dashboard");

    // How ordering works.
    add("section-how-it-works", "How ordering works", ui.guide({
      label: "How ordering works",
      eyebrow: "How it works",
      title: "From link to delivery in three steps",
      description: "No complicated setup. Choose a service, paste a public link and follow progress on your dashboard.",
      items: [
        {
          title: "Pick a service",
          text: "Filter by platform, compare delivery speed and read the notes for the one you need."
        },
        {
          title: "Paste your link",
          text: "Add your public profile or post link and choose the exact quantity."
        },
        {
          title: "Watch it deliver",
          text: "Your order moves from pending to in progress to completed. Follow it live on your Orders page."
        }
      ],
      action: ui.row([
        ui.btn("Start an order", "/neworder", "primary")
      ], { gap: "12px" })
    }), "dashboard");
  });
})();
