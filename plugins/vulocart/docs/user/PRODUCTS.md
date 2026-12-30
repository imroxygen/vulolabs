# Products

## What it does

**Products** is where you add, price, photograph and organize everything you sell. A product can be a physical item, a download, a course, a service, a membership, a booking, a rental, a bundle, a donation or a gift card.

## Why it matters

A shopper can only buy a product that is **Published** and has a **price**. Good names, photos and descriptions are what sell it.

## The product list

**Products → All Products** lists every product.

Each row shows the product (name, image, type, SKU and status), its price, and the actions you can take on it: **Edit**, **Quick edit**, **Duplicate** and **Delete**.

What you can do:

- Show the products as a **List** or a **Grid** (**Layout**).
- **Search** by title or SKU, and filter by **Status**, **Type** and **Category**.
- **Save view** keeps your current status, type, category and search as a tab you can open again. **Delete saved view** removes it.
- **Quick edit** changes name, status, SKU, catalog visibility, regular and sale price, availability, units in stock and "Featured" without leaving the list. **Open full editor** goes to the full page.
- **Stock is enforced** for products that track it: shoppers cannot buy more than you have, and a product marked out of stock cannot be bought at all. Units come off when the order is **paid**, not when it is placed, and are not put back on a refund. Set availability to **backorder** to keep selling at zero. Drafts and archived products cannot be bought.
- **Duplicate** copies a product into a new draft ending in "(Copy)". The copy gets its own SKU, because a SKU belongs to one product.
- **SKUs are filled in for you.** While the SKU field is empty, it shows the SKU the product will get, made from its name (*Blue Bottle* becomes `BLUE-BOTTLE`, the next one `BLUE-BOTTLE-2`), and saving uses it. Type your own and that one is saved instead. You can change the SKU at any time.
- **Select several products** to change status, price, sale price or stock for all of them in one go ("Fill in only what you want to change"), or to delete them.
- **Export** downloads the list as CSV.

Some badges help you spot problems: **Marked out of stock**, **No price** (cannot be bought yet), **Hidden** (not shown in the shop or search).

## Add a product

1. Go to **Products → Add New**.
2. On the **What are you selling?** screen pick a type (Physical, Digital, Subscription, Course, Service, Membership, Booking, Rental, Bundle, Donation, Gift card). Each card lists its kinds; click one to start with it (or click the card for the first). For example Physical → *Simple*, *Variable* (sizes, colours and other options; needs the Product Variants module, and shows locked until it is on), *Pre-order*, *Made to order* or *Auction* (each needs its module in VuloCart Pro). You can turn this screen off under Settings → General ("Start with What are you selling?"); then you pick the type on the product page.
3. Fill in the cards below and press **Save**. The **Setup progress** box tells you what is still missing and shows **Ready to publish** when the basics are done.
4. Set the status to **Published** (**Change status**) when you want it in the shop.

### The cards

| Card | What you enter |
|---|---|
| **Product Details** | Name, short description (one-line summary) and full description. You can mark a product **Featured** |
| **Pricing** | One or more prices (amount, optional sale amount) and the currency. A product can have several prices, for example sizes or tiers; one is the default. Pro adds recurring prices |
| **Type Details** | Fields that only matter for this type, for example lessons and skill level for a course, the goal and lowest amount for a donation, billing interval for a subscription, denominations for a gift card |
| **Variants** | Shown for a Variable product: its options (size, colour) and one variant per combination, each with its own price and stock. See [Variable products](#variable-products) |
| **Inventory** | **Track stock**, units on hand, availability (In stock, Out of stock, Available on backorder) and a running-low warning. Shown only for types that have stock |
| **Shipping** | Weight (in kg, g, lb or oz: pick the unit next to the field, and the shop shows the weight in that unit), package size (length, width, height) and shipping class (Standard, Fragile, Oversized, Free shipping). With the Pro **Shipping** features on, also the customs code, the country it was made in, and a switch for products that cannot be returned. Shown only for types that ship, so checkout can price delivery |
| **Policies & related products** | Shipping, refund and cancellation policies, **Related products** to recommend, and **Checkout add-ons** (shown with VuloCart Pro). Search for the products by name |
| **Search & content** | How the listing appears in search, a **Specifications** table, **Frequently asked questions** and **Translations** |
| **Images** | The featured image (cards and the top of the product page) and more photos |
| **Catalog & Sourcing** | Category, tags, brand and collections |
| **Embed code** | Ready-to-paste code to sell this product from any page with the VuloCart SDK (available once the product exists) |

A card only appears if you cannot sell that kind of product without it. A donation never asks for a shipping policy.


### Checks before saving

VuloCart warns you when:

- the name is empty ("Give this product a name"),
- there is no price ("Add a price before publishing - enter 0 if it is free"),
- stock is tracked but no quantity is entered,
- units in stock is 0 but the product is not marked out of stock.

### Other actions in the editor

- **View** (or **Preview**, for a draft) opens the product page.
- **Back to "What are you selling?"** returns to the type screen while you add a product.
- **More actions** holds extra actions; Pro adds "Save as template".
- A **Storefront preview** shows how the card will look as you type.

## Variable products

A Variable product is one product sold in several options, such as a T-shirt in three sizes and two colours. Each combination (Small / Red) is a **variant** with its own price and stock. It needs the **Product Variants** module, which is on in a new store.

1. On **What are you selling?** choose **Variable product** (or a Physical product of kind *Variable*), enter the name and save.
2. In the **Variants** card click **+ Add an option**. Name it (*Size*) and add its values (*S*, *M*, *L*). Click **Done**. Add up to three options.
3. Every combination appears as a row. Enter each one's **Price** and **Qty** (stock). Leave Qty empty for unlimited; 0 shows the variant as sold out. **Same price for all** fills every row at once.
4. Use ▾ on a row for its **Sale price**, **SKU**, **Barcode**, weight, photo and a note. **Fill empty SKUs** makes SKUs for the rows without one.
5. Switch a row off to hide that combination from the store. Save the product.

A product can have up to 250 variants. The product's own price becomes the lowest price of its variants that are on.

**In the store:** the product page shows one dropdown per option, and the price, stock and *Add to cart* follow the combination chosen. Product cards and the product page show the price range, lowest to highest (for example $10.00 – $30.00), as WooCommerce does, and cards send shoppers to the product page to choose. A sold-out combination cannot be added; the cart says how many are left when stock is low.

**After the sale:** the cart, checkout and order show the chosen options ("Size: M, Colour: Red"), and a paid order takes the units off that variant's stock. Shipping uses the variant's weight when it has one.

Switching the module off keeps everything: existing Variable products stay as they are but cannot be bought until it is back on.

## Digital products

A **Digital** product is delivered once the order is paid. The buyer gets their own link on the thank-you page, in the order email and under **Downloads** in their account. A refund or failed payment takes the link away.

| Kind | What you enter | What the buyer gets |
|---|---|---|
| **File download** | Upload the file (it is kept in a private folder, not reachable by its address), choose one from the **Media Library** (anyone who has its address can open it) or give a URL. Optionally a download limit and a number of days the link lasts | A link that sends the file |
| **Online access** | The address of the page they get access to. With VuloCart Pro's **Digital Files** module, also how many days the access lasts | A link that opens that page |
| **Software & keys** | The file, how many sites a key works on and for how long. Needs VuloCart Pro's **Software Licensing** module | A license key, and a link that sends the file |

**On an Nginx server**, ask your host to block direct access to `wp-content/uploads/vulocart-downloads/`. VuloCart protects the folder by itself only on servers that read `.htaccess` files, such as Apache.

**Several files in one product** need VuloCart Pro's **Digital Files** module. Without it, a product has one file; to sell more, put them in a ZIP file.

**Online access to a page of your own site.** If the address is a page or post of this site, VuloCart locks it: only buyers who came through their access link (and you, or anyone who can edit the page) see its content. Anyone else, including someone given the page's address, sees a notice instead. The page is kept out of search engines and out of page caches. Access ends when the buyer's link stops working, for example after a refund.

**Online access to another site** (a course platform, a community, a video host) cannot be locked by VuloCart: the buyer is sent to that address and can see it. Protect it on that site, for example with a login.

A cart with only digital products skips shipping, and the checkout asks only for the country, region and postcode it needs for tax.

## Product types you can turn off

Under **Products → Product Types** you can switch off types you never sell, so they are not offered when adding a product. Existing products keep working. At least one type must stay on. See [ORGANIZING-PRODUCTS](ORGANIZING-PRODUCTS.md).

## Settings explained

| Setting | Where | What it does |
|---|---|---|
| Store currency | Settings → General | Currency for new products (ISO code such as USD, EUR, GBP, INR) |
| Start with "What are you selling?" | Settings → General | Start new products on the type screen |
| Low stock threshold | Settings → General | Quantity at or below which a product counts as low stock |
| Product listing and columns | Settings → General | How the shop shows products: Grid, Compact, List or Showcase, and 2 to 5 columns |

## Related

- [ORGANIZING-PRODUCTS](ORGANIZING-PRODUCTS.md) - categories, brands, attributes
- [CHECKOUT](CHECKOUT.md) - showing products in your shop
- [REVIEWS](REVIEWS.md)

## What shoppers see on a product page

Besides the details, shoppers get these automatically (each is also a block you can place or remove in the page editor):

- **Reviews** with the rating breakdown and a form (see [REVIEWS](REVIEWS.md)).
- **Related products**. With VuloCart Pro, the Marketing card also adds **Complete the set** (the add-ons you picked on the product screen, optionally as a "bought together" list with one button).
- **Share** links (X, Facebook, WhatsApp, email, copy link).
- **Notify me** when the product is sold out is part of VuloCart Pro (Inventory): shoppers leave an email and get one message when you save the product as available again.
- **Recently viewed** products, remembered in the shopper's browser.
- **Compare**: add the **Product Compare** block to one page, and every card gets a "Compare" tick (up to four products) with a floating link to that page.
