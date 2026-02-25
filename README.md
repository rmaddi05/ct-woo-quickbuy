# CT WooCommerce Quick Buy

![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-blue?logo=wordpress)
![WooCommerce](https://img.shields.io/badge/WooCommerce-6.0%2B-purple?logo=woocommerce)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-purple?logo=php)
![License](https://img.shields.io/badge/License-GPL%20v2-green)

Add a **"Buy Now"** button to your WooCommerce products that skips the cart entirely and takes customers directly to checkout. Reduce checkout friction and boost conversion rates.

---

## ✨ Features

- ⚡ **Skip Cart** — Customers click Buy Now → land directly on checkout, pre-loaded
- 🛍 **Variable Products** — Handles variable products via AJAX (adds selected variation then redirects)
- 🎨 **Fully Customizable** — Button text, position, color, style (solid/outline) all configurable
- 📍 **Flexible Placement** — Before/after/below Add to Cart button, or in shop loops
- 🚫 **Category Exclusion** — Hide the button for specific product categories
- 🔒 **Nonce-Verified** — Every cart action is nonce-verified for security
- 💨 **Lightweight** — CSS/JS only loaded on product pages. Zero impact elsewhere.

---

## 🚀 Installation

1. Download or clone into `wp-content/plugins/ct-woo-quickbuy/`
2. Activate from **Plugins → Installed Plugins**
3. Configure at **WooCommerce → Quick Buy**

---

## ⚙️ Settings

Navigate to **WooCommerce → Quick Buy** in your admin:

| Setting | Options |
|---------|---------|
| Button Text | Any text (default: "Buy Now") |
| Button Position | Before / After / Below Add to Cart |
| Skip Cart | ✅ Enable to go directly to checkout |
| Button Style | Solid \| Outline |
| Button Color | Color picker |
| Show On | Single product \| Shop loops |
| Exclude Categories | Comma-separated category IDs |

---

## 🧪 How It Works

**Simple Products**
```
User clicks Buy Now
  → Cart is emptied
  → Product added to cart
  → User redirected to /checkout/
```

**Variable Products**
```
User selects variations + clicks Buy Now
  → AJAX request with variation data
  → Cart is emptied, variation added
  → JavaScript redirects to /checkout/
```

---

## 🎯 Conversion Impact

Studies show that reducing steps to checkout increases purchase completion by 15–35%. This plugin eliminates the cart page entirely for customers who are ready to buy.

---

## 📄 License

GPL v2 or later.
