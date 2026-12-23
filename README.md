# Plant Farm

A native iOS plant shopping and plant-care companion app, built with SwiftUI (MVVM), backed by a Laravel REST API, a Filament admin dashboard and a web portal for delivery drivers.

## Tech Stack

- **iOS App:** Swift, SwiftUI, MVVM, Combine, async/await networking
- **Plant recognition & health check:** two Core ML image classifiers (Create ML) run on-device through Vision
- **Backend:** Laravel 13 (PHP 8.4) REST API
- **Admin dashboard and driver portal:** Filament 5
- **Database:** MySQL 8 (via Docker), phpMyAdmin

## Prerequisites

- [Xcode](https://developer.apple.com/xcode/) (latest version recommended)
- [PHP 8.2+](https://www.php.net/) with the `gd` and `exif` extensions (for delivery photos), and [Composer](https://getcomposer.org/)
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) — runs MySQL

## Dependencies

**iOS** — resolved automatically by Swift Package Manager on first open
(File → Packages → Resolve Package Versions if it doesn't):

- [UIColor-Hex-Swift](https://github.com/yeahdongcn/UIColor-Hex-Swift)
- [Google Maps iOS SDK](https://github.com/googlemaps/ios-maps-sdk)

**Backend** — installed via `composer install` (see below).

## Installation

### 1. Start the database

```bash
cd PP-Backend
docker compose up -d
```

Starts MySQL on port `3307` and phpMyAdmin on port `8080`.

### 2. Set up the Laravel backend

```bash
cd PP-Backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Migrations create every table and are safe to re-run — they skip anything that
already exists, so an existing database keeps its data.

Seed the plant catalog (only needed on a fresh database):

```bash
php artisan db:seed --class=PlantSeeder
```

### 3. Create an admin account

```bash
php artisan make:filament-user
```

Then mark that user as an admin so they can open the dashboard:

```bash
php artisan tinker --execute="App\Models\User::where('email','YOUR_EMAIL')->update(['role' => 'admin']);"
```

### 4. Run the API server

```bash
php artisan serve --host=0.0.0.0 --port=8001
```

`--host=0.0.0.0` is required for a physical iPhone to reach it.

Verify:

```bash
curl http://localhost:8001/api/plants
```

### 5. Point the iOS app at your machine

The address is set in [`PP/Frontend/Core/Networking/Endpoint.swift`](PP/Frontend/Core/Networking/Endpoint.swift):

- **Simulator:** `http://127.0.0.1:8001`
- **Physical iPhone:** `http://MacBook-Pro-16inch.local:8001`, the Mac's name on the local network, which stays the same when its IP changes

On a different Mac, put that Mac's name there instead. This prints it:

```bash
echo "$(scutil --get LocalHostName).local"
```

You can also override the address at launch without editing code, for example to use an IP
(`ipconfig getifaddr en0`) on a network where the name doesn't work. In Xcode, *Product → Scheme →
Edit Scheme → Run → Arguments*, add:

```
-APIBaseURL http://<YOUR_LOCAL_IP>:8001
```

(or set an `API_BASE_URL` environment variable to the same value).

> A physical iPhone must be on the **same Wi-Fi network** as your Mac.

### 6. Run the iOS app

Open `PP.xcodeproj`, pick a simulator or device, and press `Cmd + R`.

## Plant recognition & health check (Scan tab)

The Scan tab identifies a plant from the camera or a library photo, checks it
for common problems, and suggests matching products from the shop — all
on-device. Two Create ML image classifiers in `PP/Frontend/ML/` do the work
(each ~70 KB; they sit on top of iOS's built-in scenePrint feature extractor,
and Xcode compiles them into the app automatically):

| Model | Answers | Trained on | Labels |
|---|---|---|---|
| `PlantClassifier.mlmodel` | Which plant is this? | `PlantData/` | aloe vera, cactus, chinese evergreen, fiddle leaf fig, lucky bamboo, mango tree, monstera, peace lily, pothos, snake plant, spider plant, ZZ plant |
| `PlantHealthClassifier.mlmodel` | Does it look unwell? | `PlantSymptoms/` | healthy, yellow leaves, brown tips, leaf spots, wilting, pests, powdery mildew |

**Code:** [`ImageClassifier.swift`](PP/Frontend/Features/Scan/ImageClassifier.swift)
loads either model and runs it through Vision; [`PlantSpecies.swift`](PP/Frontend/Features/Scan/PlantSpecies.swift)
and [`PlantSymptom.swift`](PP/Frontend/Features/Scan/PlantSymptom.swift) map
each label to display text — care tips and catalog keywords for species
(`PlantsStore.plants(matching:)`), likely cause and what to do for symptoms;
[`ScanViewModel.swift`](PP/Frontend/Features/Scan/ScanViewModel.swift) runs
both models on the photo; [`ScanView.swift`](PP/Frontend/Features/Scan/ScanView.swift)
shows the top species candidates, the health verdict, care info and shop matches.

The result sheet always presents a *ranked guess*, never a verdict: a photo of
something outside the known classes still gets scores, so the sheet shows the
alternatives and flags low confidence. The health check is worded as a
"possible issue" with the usual cause and fix, not a diagnosis. If the health
model is missing from the bundle the card is simply not shown.

The health model is trained on real photos (about 5 per plant per symptom,
plus the 180 PlantData photos as `healthy`) and scores ~75–78% on held-out
photos. `wilting` has no photos yet, so it is not in the model. More real
photos per symptom is the way to improve it — see below.

> **Simulator:** Create ML image classifiers can't run in the iOS Simulator
> (Vision's scenePrint engine fails with "Failed to create espresso context").
> The Scan tab shows a message saying so; test recognition on a real iPhone.

### Training data layout

The label is always the **top-level folder name**, and it must match a raw value
of `PlantSpecies` / `PlantSymptom` in the app. No annotation file is needed;
Create ML labels by folder.

```
PlantData/                    one folder per species
├── aloe_vera/       aloe_vera_01.jpg …
├── cactus/
├── …
└── zz_plant/

PlantSymptoms/                one folder per symptom, sub-folders per plant
├── healthy/
│   ├── monstera/    …jpg
│   └── snake_plant/ …jpg
├── yellow_leaves/
│   ├── monstera/
│   └── pothos/
├── brown_tips/  leaf_spots/  wilting/  pests/  powdery_mildew/
└── README.txt
```

Symptoms are pooled across plants on purpose: yellowing, spots or mildew look
much the same on any houseplant, so one folder of "yellow_leaves" photos from
many plants teaches the model far more than a dozen tiny per-plant sets would.
The plant sub-folders are only there to keep photos organised — add any plant,
including ones the species model doesn't know. Aim for 20+ real photos per
symptom, from several plants, close enough to see the leaf surface.

### Retraining

From the repo root (about ten seconds each):

```bash
swift TrainPlantClassifier.swift /path/to/PlantData
```

```bash
swift TrainPlantClassifier.swift /path/to/PlantSymptoms
```

The script holds back every 5th photo of each class, prints the accuracy on
those unseen photos (and which classes were confused), then retrains on
everything and writes the model straight into `PP/Frontend/ML/` — the next
build of the app uses it. It also warns about synthetic `sample_` photos and
lists folders that have no photos yet (those classes are simply left out until
photos arrive). A model is a frozen file: it doesn't learn from new photos on
its own, so re-run the command whenever you add or change training photos.

The species model scores ~83–92% on held-out photos with 15 photos per species;
more photos per species — especially of the leafy green ones that get confused
(monstera / pothos / fiddle leaf fig) — is the most effective way to improve it.
The health model scores ~75–78%; its confusions are leaf spots vs pests and
yellowing vs brown tips, so close-up photos of those help most. The script
picks augmentation per dataset (none for PlantData's uniform studio shots,
crop + flip + exposure for PlantSymptoms' varied photos) — both were measured.

### Using the Create ML app instead

File → New Project → **Image Classification** (not *Multi-Label* — that
template wants loose images plus an `annotations.json` and won't accept a
folder of sub-folders). Drag the photo folder onto *Training Data*, set
Feature Extractor to *Image Feature Print V2*, leave augmentations off, press
Train, then *Output → Get* and save over the matching file in
`PP/Frontend/ML/`.

`PlantData` can be dragged in as-is. The Create ML app only looks at photos
**directly inside** each class folder, so `PlantSymptoms` (which has plant
sub-folders) needs a flattened copy first:

```bash
swift TrainPlantClassifier.swift --flatten /path/to/PlantSymptoms
```

That writes `PlantSymptoms-for-CreateML` next to it; drag that one in.

### Looking at a trained model

The Create ML app can't open a `.mlmodel` — it only produces them. Xcode can:
click either model in `PP/Frontend/ML/` to see its metadata and class labels,
and use the **Preview** tab to drop in photos and watch the predictions. That
runs on the Mac, so it's the quickest way to try photos without a phone.

To add a species: add its folder of photos, retrain, and add a case to
`PlantSpecies` with its display name, care tips and catalog keywords. To add a
symptom: same, with a case in `PlantSymptom` (display name, likely cause, what
to do).

## Admin Dashboard

Open **http://localhost:8001/admin** and sign in with your admin account.

| Section | What you can do |
|---|---|
| **Dashboard** | Revenue (total and this month), order count with pending backlog, customer count, catalog size and average rating. Plus a 30-day revenue line chart, an orders-by-status doughnut, and a best-sellers table. Cancelled and rejected orders are excluded from revenue. |
| **Plants** | Add, edit, and delete catalog products. Upload a product image, pick a category, set price/discount, and toggle "Show in Popular". Switch **In stock** off (in the form or straight from the table) when a plant sells out: the app marks it "Out of stock" and orders for it are refused. The **Care** section fills the tiles on the plant's page and pre-fills Add a plant; the app hides whatever is left empty, and the "No care info yet" filter lists the plants still to do. Changes appear in the app on next refresh. |
| **Orders** | Review customer orders and their line items, and change order status. Setting a status to Confirmed / Cancelled / Rejected / Delivered automatically sends the customer an in-app notification, which opens the order when tapped. The badge in the sidebar counts new orders nobody has confirmed yet. |
| **Banners** | The slideshow at the top of the app's Home screen. Upload a 16:9 image, describe it for VoiceOver, drag to reorder, link it to a plant's page, or switch it off. With every banner off the app shows no slideshow; if the banners can't be loaded it falls back to `photo1`–`photo4`. |
| **Perks** | The cards near the end of Home, such as "Free delivery". Set the icon, title and subtitle in English and Khmer (English is shown where the Khmer is empty), drag to reorder, or switch one off. They are only text: nothing in them changes prices or delivery fees, so only promise what the shop gives. Home leaves the section out when every card is off or they can't be loaded. |
| **Reviews** | Moderate customer reviews — hide or unhide them. Hidden reviews disappear from the app and stop counting toward a plant's rating, but the text is kept and the author can still see it. Admins can't author or edit review text. The **Reports** column and the red badge in the sidebar count reviews customers have reported from the app; open one to see who reported it and why. |
| **Deliveries** | **Ready for delivery** on a confirmed order's page sends it out to the drivers (see below). Follow every order that was sent out: who has it, when it was ready, accepted, picked up and delivered, and the cash collected. The tabs show what is waiting for a driver, in progress or failed; the red badge in the sidebar counts failed ones. Below the list are totals per driver. |
| **Users** | View customers, drivers and admins. Create a driver or another admin, or change what an account can do with its **Role**. |

Uploaded product images are written to `public/uploads/plants/` and served at
`/uploads/plants/<filename>`; banners go to `public/uploads/banners/`.

After pulling the care, stock, banner and perk changes run `php artisan migrate` once.
Every existing plant starts in stock and without care info.

The care options are listed in both `PlantForm.php` and the app (`PlantCare.swift`
and `CareLevel` in `MyPlantModel.swift`). Change them together: the app hides an
option it doesn't know, and `PlantCatalogTest` fails when the two lists differ.

### Managing your own admin account

Click your avatar (top right) → **Profile** to change your own name, email, and
password. Only accounts with the Admin role can sign in to the panel at all.

To add another admin: **Users → New user**, fill in name/email/password and
set **Role** to Admin.

## Deliveries and the driver portal

Drivers use a web page made for phones, at **http://localhost:8001/driver**. On
their phone, open it with the Mac's address instead
(`http://<YOUR_MAC>.local:8001/driver`). The phone has to be on the same Wi-Fi
until the backend runs on a public HTTPS address.

**Adding a driver.** In the dashboard: **Users → New user**, fill in
name/email/password and set **Role** to Driver. They sign in at `/driver` with
that email and password. A driver account can't open `/admin`, and an admin or
customer account can't open `/driver`.

**How a delivery goes:**

1. The admin confirms the order and clicks **Ready for delivery**. Every driver
   sees it under Available, or the admin picks one driver.
2. The first driver to accept gets it. Only now do they see the customer's
   name, phone number, address, notes and location.
3. **Picked up** sets the order to In Transit and tells the customer it's on
   the way.
4. **Delivered** sets the order to Delivered. If it isn't paid yet, the driver
   first confirms they collected the cash, which marks the order as paid. They
   can add a photo, which the customer sees on the order.
5. **Couldn't deliver** asks for a reason. The order stays In Transit and shows
   up under Failed until the admin sends it out again with **Try again**, marks
   it as delivered or cancels it.

The admin can change the driver at any point, or use **Mark as delivered** for a
customer who came to the shop. Once a delivery is finished, the driver no longer
sees the customer's details.

**Cash.** What a driver collected adds up under Cash to hand in, on their own
dashboard and in the admin's driver totals. **Received** clears it. A driver who
still has a delivery or cash can't be deleted.

**Location.** An order to the address the app suggests carries the phone's
position. For an address the customer types, the app looks it up on Apple Maps
and saves the location only if they confirm it. Without a location, the
driver's map buttons search for the typed address.

The dashboard and the portal show times in `SHOP_TIMEZONE` (`Asia/Phnom_Penh`).
The customer sees the driver's first name, the times and the photo in the app.
Until [push notifications](#push-notifications) are switched on, news about an
order only shows once they open it.

## Where data lives

Three separate places — a backup needs **all** of them:

| What | Where | Notes |
|---|---|---|
| Database (users, plants, orders, notifications) | Docker volume `pp-backend_pp_mysql_data` | Managed by Docker, not a folder you can browse on macOS. Survives `docker compose down`, but **`docker compose down -v` deletes it permanently.** |
| Images (plants, banners, categories, avatars) | `PP-Backend/public/uploads/` | Ordinary files on disk. Deleting the project folder deletes them. |
| Delivery photos | `PP-Backend/storage/app/private/deliveries/` | Also ordinary files, but not public: the customer gets a link that expires. |

Because they are independent, restoring one without the other leaves broken
image links (a plant row pointing at a file that no longer exists, or vice versa).

Back up the database:

```bash
docker exec pp_mysql mysqldump -uroot -proot pp_database > backup.sql
```

Restore it:

```bash
cat backup.sql | docker exec -i pp_mysql mysql -uroot -proot pp_database
```

> `docker-compose.yml` pins `name: pp-backend` so the volume name never changes.
> Without that, running compose from a renamed folder would create a new empty
> database and look like all the data disappeared.

## API Endpoints

All under `/api`. Errors use real HTTP status codes (401, 404, 422, 429…) and
still carry the usual `{ "success": false, "message": "…" }` body.

**Signing in.** `login` and `register` return a Sanctum `token`; send it as
`Authorization: Bearer <token>` on every request marked *token* below. The
server takes the user from the token and ignores any `user_id` in the request,
so no one can read or change another customer's data. Tokens last 30 days
(`SANCTUM_EXPIRATION`, in minutes); the app stores its token in the Keychain
and signs out when the server answers 401. After pulling this change run
`php artisan migrate` once to create the `personal_access_tokens` table.

| Method | Endpoint | Auth | Purpose |
|---|---|---|---|
| `POST` | `/register`, `/login` | | Create an account / sign in; both return a token |
| `POST` | `/forgot_password`, `/reset_password` | | Email a reset code / set a new password with it |
| `GET` | `/user` | token | The signed-in user (used to restore a saved session) |
| `POST` | `/logout` | token | Revoke this device's token |
| `POST` | `/change_password_code`, `/change_password` | token | Send the signed-in user a code / set a new password with it (`code`, `password`) |
| `DELETE` | `/user` | token | Delete the account and everything it owns (`password` to confirm) |
| `PUT` | `/update_profile` | token | Change display name |
| `POST` | `/upload_avatar` | token | Upload profile photo (base64) |
| `GET` | `/plants` | | Plant catalog, with care info and whether each plant is in stock |
| `GET` | `/banners` | | Home screen banners that are switched on, in order |
| `GET` | `/perks` | | Home screen perk cards that are switched on, in order, in English and Khmer |
| `GET` | `/reviews` | optional | Plant reviews; with a token, also your own review |
| `POST` `DELETE` | `/reviews` | token | Post/edit or delete your review |
| `POST` | `/reviews/{id}/report`, `/reviews/{id}/block` | token | Report a review (`reason`: `spam`, `offensive`, `misleading`, `other`) / block its author |
| `GET` `DELETE` | `/blocked_users`, `/blocked_users/{id}` | token | The reviewers you blocked / unblock one |
| `GET` `POST` `DELETE` | `/my_plants` | token | Personal plant tracker |
| `GET` `POST` | `/orders` | token | Order history with its delivery, checkout (`payment_method`: `khqr`, `card` or `cod`; `contact_phone` is required, `delivery_notes`, `latitude` and `longitude` are optional) |
| `POST` | `/orders/{id}/cancel` | token | Cancel your own order while it is still pending and unpaid |
| `POST` | `/orders/{id}/payments` | token | Start paying an order with ABA PayWay (`method`: `khqr` or `card`) |
| `GET` | `/orders/{id}/payment` | token | The latest payment attempt, re-checked with PayWay while it's open |
| `POST` | `/orders/{id}/payment/cancel` | token | Close the open PayWay transaction; the order stays unpaid |
| `POST` | `/payway/callback` | | PayWay's pushback; the server re-checks the transaction with PayWay |
| `GET` `PUT` `DELETE` | `/notifications` | token | Notifications (`order_number`: the order to open), mark read, clear |
| `PUT` `DELETE` | `/push_device` | token | Turn push notifications on for this phone (`token` from Apple, `environment`: `sandbox` or `production`, `language`: `en` or `km`) / off |

Customers can only cancel a pending order; every other status change is made
by an admin in the dashboard or a driver in the portal. The old `<name>.php` aliases were removed — those
builds of the app never received a token, so they can't sign in any more.

**Password reset.** `forgot_password` emails a 6-digit code (valid 60 minutes,
stored hashed in `password_reset_tokens`) and gives the same answer whether or
not the account exists. `reset_password` takes `email`, `code` and `password`;
five wrong codes throw the code away, and a successful reset signs the account
out on every device. With the default `MAIL_MAILER=log` no email is actually
sent — the message, code included, is written to `storage/logs/laravel.log`.
Set the `MAIL_*` values in `.env` to a real SMTP server to deliver it.

**Placeholder code.** Until real delivery is set up, `OTP_PLACEHOLDER_CODE`
makes every password code that fixed value and sends nothing. It defaults to
`123456` when `APP_ENV=local` and is off otherwise. While it is on, anyone who
knows a customer's email can reset their password, so leave it empty on a public
server. It never works for driver and admin accounts, which always get a real
code. Changing the password from Profile uses the same codes
(`change_password_code`, then `change_password`) and signs out every other
device.

**Deleting an account.** `DELETE /user` checks the password, then removes the
user with their orders, saved plants, reviews, notifications, tokens and
profile photo. Orders still pending and unpaid go with the account (an open
PayWay transaction is closed first). An order that is paid, confirmed or on its
way blocks the deletion until it is delivered, and admin accounts can only be
removed in the dashboard. A finished delivery stays for the driver's totals, but
without the order, the photo or anything else about the customer.

**Reported reviews and blocks.** A reported review disappears for the person
who reported it and shows up under Reviews in the dashboard; everyone else
still sees it until an admin hides it. Blocking hides everything that reviewer
wrote from the person who blocked them.

Reviews are one-per-customer-per-plant: posting again edits the existing one
rather than stacking. A plant's `rating` and `counting` are a cache recomputed
from its visible reviews on every change, so they can't drift.

## Privacy policy, terms and support pages

The app shows its Privacy Policy and Terms of Use from Profile → About, from the
Help Center and on the sign-up form
([`LegalDocument.swift`](PP/Frontend/Features/Profile/Legal/LegalDocument.swift)).
The backend serves the same text at `/privacy` and `/terms`, plus a contact
page at `/support`, for the App Store listing's Privacy Policy and Support
URLs; change both copies together. The contact details on those pages come from
`SUPPORT_EMAIL` and `SUPPORT_PHONE` in `.env`, and in the app from `HelpContact`
in [`HelpView.swift`](PP/Frontend/Features/Profile/Help/HelpView.swift).

## Online payment (ABA PayWay)

ABA KHQR and Credit/Debit Card are paid through
[ABA PayWay](https://developer.payway.com.kh). Cash on delivery skips it.
The checkout follows ABA's Merchant Integration Guidelines: the method names and
wording are theirs, and the logos in `Assets.xcassets/PayWay` are exported from
their guideline file, so don't redraw, tint or stretch them.

1. Put the keys from ABA's email in `PP-Backend/.env` (they stay on the server;
   the app never sees them):

   ```
   PAYWAY_BASE_URL=<API URL>
   PAYWAY_MERCHANT_ID=<Merchant ID>
   PAYWAY_API_KEY=<Public key>
   ```

   The API URL can be pasted exactly as ABA wrote it (for example
   `https://checkout-sandbox.payway.com.kh/api/payment-gateway/v1/payments/purchase`):
   the server keeps the part before `/api/` and adds each endpoint's path
   itself. The RSA key pair isn't needed for checkout (PayWay only uses it for APIs
   such as refunds). For production, switch the URL to
   `https://checkout.payway.com.kh` and use the production keys.
2. Run `php artisan migrate` once (adds the `payments` table and the
   payment columns on `orders`).
3. In the PayWay merchant portal, upload the shop logo (300 × 300 JPG or PNG, 3 MB
   at most) and set the business name; both appear on PayWay's card form, and
   the name appears in bank apps when a KHQR code is scanned.

If a payment can't start, `storage/logs/laravel.log` says why. `Wrong Hash` means
`PAYWAY_MERCHANT_ID` and `PAYWAY_API_KEY` don't belong together (the key is 40
characters); `wrong domain` means ABA wants this server's IP whitelisted.

**How a payment works.** The app places the order (unpaid), then asks the
server to start a PayWay transaction for the order's server-side total.
ABA KHQR opens ABA Mobile when it's installed and always shows the KHQR code, to
scan or download. Cards open PayWay's own card form inside the app, so card
numbers go straight to ABA. Every purchase sends `payment_gate=0`: a merchant
profile that also has PayWay's QR Payment API answers with QR data instead of
the card form without it. While the customer pays,
the app asks the server every few seconds; the server asks PayWay's
check-transaction API and marks the order paid only when PayWay says
`APPROVED` for exactly that amount. Nothing the app sends can mark an order
paid, and PayWay's pushback (`PAYWAY_RETURN_URL`, optional) only triggers the
same check. Cancelled, declined or expired payments leave the order unpaid;
the customer can pay later from My Orders, and starting again closes the old
transaction first. A paid order can no longer be cancelled from the app.

Sandbox test cards are on PayWay's
[resources page](https://developer.payway.com.kh/resources-3305682f0.md).

## Push notifications

When an order is placed, confirmed, on its way, delivered, paid, rejected or
cancelled, the news also appears on the customer's lock screen, in the language
they use in the app. Tapping it opens the order. Drivers don't get any, because
their portal is a web page.

This needs a paid [Apple Developer Program](https://developer.apple.com/programs/)
membership. Until it's switched on, nothing is sent and the app never asks about
notifications.

1. In Xcode, open the **PP** target → **Signing & Capabilities**, choose the paid
   team, then **+ Capability → Push Notifications**.
2. On [developer.apple.com](https://developer.apple.com/account/resources/authkeys/list),
   under **Certificates, Identifiers & Profiles → Keys**, create a key with
   **Apple Push Notifications service (APNs)** and the environment **Sandbox &
   Production**, so it works for builds from Xcode and from the App Store. The
   file can only be downloaded once, so keep a copy somewhere safe.
3. Put the file (`AuthKey_<key id>.p8`) in `PP-Backend/storage/app/private/`,
   which git ignores, and both ids in `PP-Backend/.env`:

   ```
   APNS_KEY_ID=<the 10 characters in the file's name>
   APNS_TEAM_ID=<Team ID, under Membership details>
   ```
4. Run `php artisan migrate` once (adds the `push_devices` table), and keep this
   running next to the server. It does the sending:

   ```bash
   php artisan queue:work
   ```

   Restart it after changing code or `.env`. If you'd rather not run it, set
   `QUEUE_CONNECTION=background` in `.env`: pushes then go out without it, but
   aren't tried again when Apple's server has a problem.

If nothing arrives, `storage/logs/laravel.log` says why.

**How it works.** The app asks for permission right after an order, not at
launch, and sends the server the token Apple gave the phone. `push_devices` has
one row per signed-in phone. It goes when the customer logs out, changes the
password on another phone, deletes the account or turns notifications off, and
when Apple says the app is gone. The wording is in
[`OrderObserver.php`](PP-Backend/app/Observers/OrderObserver.php) and the Khmer
in [`lang/km.json`](PP-Backend/lang/km.json); a sentence that isn't there arrives
in English.

## Project Structure

```
Plant_Farm/
├── PP.xcodeproj
├── TrainPlantClassifier.swift   # Retrains either classifier (see above)
├── PP/
│   └── Frontend/            # SwiftUI app source
│       ├── App/             # Entry point, root view, tab shell, router
│       ├── Core/
│       │   ├── DesignSystem/    # Theme tokens, button styles, icon names
│       │   ├── Extensions/      # Small shared helpers
│       │   └── Networking/      # APIClient, endpoints, error type
│       ├── ML/              # PlantClassifier + PlantHealthClassifier (Create ML models)
│       ├── Models/          # Domain types + DTO/ (wire formats)
│       ├── Stores/          # ObservableObject app state (cart, orders, …)
│       ├── Components/      # Reusable views shared across features
│       ├── Features/        # One folder per screen area
│       │   ├── Auth/            # Sign in, sign up, reset password
│       │   ├── Home/            # Catalog, search, categories
│       │   ├── PlantDetail/     # Product page + reviews
│       │   ├── Cart/            # Cart
│       │   ├── Checkout/        # Checkout + order confirmation
│       │   ├── MyPlants/        # Personal plant tracker
│       │   ├── Scan/            # Camera capture, Core ML plant identification, results
│       │   └── Profile/         # Account, orders, wishlist, notifications
│       └── Platform/        # Camera, photo library, location, push notifications, MapKit wrappers
└── PP-Backend/              # Laravel API + Filament admin + driver portal
    ├── app/
    │   ├── Http/Controllers/Api/   # API endpoints
    │   ├── Jobs/                   # Push notifications, sent by the queue worker
    │   ├── Models/                 # Eloquent models
    │   ├── Observers/              # Order → notification rules
    │   ├── Services/               # ABA PayWay payments, deliveries, Apple's push server
    │   ├── Filament/Resources/     # Admin dashboard
    │   └── Filament/Driver/        # Driver portal
    ├── database/migrations/
    ├── public/uploads/             # Plant, banner, category, avatar images
    ├── routes/api.php
    └── docker-compose.yml
```

## Troubleshooting

- **App shows no plants** — confirm `php artisan serve` is running and that
  `baseURL` in `APIService.swift` matches your current LAN IP (it changes
  between networks).
- **Database connection refused** — check `docker ps` shows `pp_mysql` running,
  and that `.env` has `DB_PORT=3307`.
- **Physical device can't connect** — the server must be started with
  `--host=0.0.0.0`, and the phone must be on the same Wi-Fi.
- **Admin or driver login is refused** — the account needs the matching role:
  admin for `/admin` (see step 3), driver for `/driver`.
- **Images 404 after adding a product** — confirm the file landed in
  `PP-Backend/public/uploads/plants/`.
