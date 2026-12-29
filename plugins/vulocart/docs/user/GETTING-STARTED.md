# Getting Started with VuloCart

## What VuloCart does

VuloCart turns your WordPress site into an online store. You add products, shoppers add them to a cart, check out and pay, and you manage the orders, customers and stock from the WordPress admin. VuloCart keeps its own data, so it does not need WooCommerce. Moving from WooCommerce, Easy Digital Downloads or SureCart? VuloCart copies your store over from the Dashboard: see [MIGRATE-FROM-WOOCOMMERCE](MIGRATE-FROM-WOOCOMMERCE.md), [MIGRATE-FROM-EASY-DIGITAL-DOWNLOADS](MIGRATE-FROM-EASY-DIGITAL-DOWNLOADS.md) or [MIGRATE-FROM-SURECART](MIGRATE-FROM-SURECART.md).

## Why use it

- One place for products, orders, customers and payments.
- A checkout that you can shorten or lengthen: from one page to a step-by-step flow.
- You can sell more than boxes: downloads, courses, services, memberships, bookings, rentals, bundles, donations and gift cards each get the right fields.
- Features you do not need can be switched off.

## About this page

This page covers what you only need once: requirements, installing, your first sale and a map of the menu. The other guides do not repeat it.

**In this guide**

1. [Requirements](#1-requirements)
2. [Install and activate](#2-install-and-activate)
3. [Set up your store](#3-set-up-your-store)
4. [Your first sale](#4-your-first-sale)
5. [Find your way around](#5-find-your-way-around)
6. [Ideas you will see everywhere](#6-ideas-you-will-see-everywhere)
7. [Where to go next](#7-where-to-go-next)

## 1. Requirements

| Requirement | Minimum |
|---|---|
| WordPress | 6.4 (6.7 or newer to get the block-template storefront pages on a block theme) |
| PHP | 8.0 |
| Pretty permalinks | Recommended, so product pages get readable addresses |
| WooCommerce | Not needed |

## 2. Install and activate

1. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the VuloCart zip and press **Install Now**.
2. Press **Activate**.
3. A new **VuloCart** menu appears in the left sidebar, together with **Orders**, **Products**, **Customers** and **Marketing**.

Activating also switches on the basics a store needs: cart, orders, customers, addresses, payments and the checkout steps. You can switch the optional ones off later under **VuloCart → Settings → Modules**.

## 3. Set up your store

On a new store, activating VuloCart opens a setup wizard. If you activated several plugins at once it does not open by itself: go to **VuloCart → Dashboard** and press **Start setup** in the To do list.

| Step | What you do |
|---|---|
| **Your store** | Choose your country, region and currency. Choosing a country fills in its currency; you can change it |
| **Payments** | Switch on at least one method. See [PAYMENTS](PAYMENTS.md) |
| **Shipping & tax** | Optional: one shipping cost per order and one tax rate. For rates by place or weight see [SHIPPING-AND-TAX](SHIPPING-AND-TAX.md) |
| **Store pages** | VuloCart creates and publishes your Shop, Cart, Checkout and My account pages. A page you already have is kept. Untick any you do not want |
| **Ready** | Add your first product or look at your shop |

Each step is saved when you press **Continue**. Press **Finish later** to leave; **Start setup** stays on the Dashboard until you finish or get your first order. Everything can be changed later under **VuloCart → Settings**.

## 4. Your first sale

1. **Add products.** Go to **Products → Add New**, choose what you are selling, give it a name and a price, and press **Save**. See [PRODUCTS](PRODUCTS.md).
2. **Check your payments.** Go to **VuloCart → Settings → Payments** and switch on at least one method: Stripe or PayPal for online payments (you need an account with the provider), or Manual payment, Bank transfer or Cash on delivery. See [PAYMENTS](PAYMENTS.md).
3. **Place a test order.** Open your Shop page (to build the pages yourself, see [CHECKOUT](CHECKOUT.md)), add a product to the cart as a shopper would, and place the order. Then open **Orders** to see it.

Until a product has a price and is **Published**, shoppers cannot buy it.

## 5. Find your way around

| Menu | What is in it |
|---|---|
| **VuloCart → Dashboard** | Today's takings, your to-do list, latest orders and sales figures |
| **VuloCart → Reports** | How your sales changed for any dates, why, and what to act on, with products, returning customers, coupons, payment methods and CSV export |
| **VuloCart → Reviews** | Product reviews waiting for you (appears while the Product Reviews module is on) |
| **Products → Inventory**, **VuloCart → Shipment / AI / Workflows / Webhooks / Emails** | Screens that need VuloCart Pro; without it they show a preview with sample data |
| **VuloCart → Settings** | General, Checkout, Payments, Shipping & Tax, Integrations, Advanced and Modules (and Licensing with VuloCart Pro) |
| **Products** | All products, Add New, Categories, Collections, Brands, Tags, Attributes, Product Types |
| **Orders** | All orders and Add New (for orders you take by phone or email) |
| **Customers** | Everyone who has bought, with their orders, addresses and notes |
| **Marketing** | Coupons; with VuloCart Pro also gift cards, pricing rules and recovery tools |

## 6. Ideas you will see everywhere

- **Product type.** What you sell. Each type asks only for the fields it needs: a course never asks for a package weight.
- **Status.** A product is *Draft* (hidden), *Published* (for sale) or *Archived*. An order has two statuses: **Payment** (Pending, Paid, Failed, Refunded) and **Fulfillment** (Draft, Pending, Processing, Shipped, Completed, Cancelled).
- **Order number.** Orders are numbered `VC-000001`, `VC-000002` and so on.
- **Modules.** Features you can switch on and off under Settings → Modules.
- **Autosave in Settings.** Settings save as soon as you change a field. There is no Save button.
- **Pro.** Features marked "Pro" need the VuloCart Pro plugin with an active license.

## 7. Where to go next

- [PRODUCTS](PRODUCTS.md) - add what you sell
- [PAYMENTS](PAYMENTS.md) and [SHIPPING-AND-TAX](SHIPPING-AND-TAX.md)
- [CHECKOUT](CHECKOUT.md) - put the store on your site
