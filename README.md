# dPanel Billing

Sell hosting, virtual servers and domains. It takes the order and the payment, makes the account on your dPanel or Proxmox server, and renews, reminds and suspends by itself.

## What it does

- A store with your own name, logo, colour and domain, in any currency; emails and invoices look the same
- Invoices with tax by country, coupons, customer credit and refunds
- Payments through SSLCommerz (also bKash and Nagad), PayPal, or by hand
- dPanel hosting and Proxmox virtual servers, on as many servers as you have; the limits of a plan are set here
- Domains through ResellerClub (LogicBoxes), Namecheap, Name.com, Dynadot or by hand, one for each ending, and a DNS editor
- A domain search with live results: from the registrar, or from the registries themselves when there is no account yet
- A cart: several hosting packages and domains in one order and one invoice
- Orders with their progress, for the customer and for the staff
- One hosting package of each type for each customer (you can turn that off), and no domain needed to order; others can help with their websites through Shared access in dPanel
- Taking over accounts, websites and packages that were made on a dPanel server, and removing those you do not want
- Buying hosting for somebody else, and credit for customers who bring new ones
- Disk and bandwidth of each hosting as a graph, from day to day
- Resellers, with their own panel, customers and discount
- Moving hosting from one dPanel server to another, with mail and DNS records
- Support tickets, an income report, an activity log, and staff who only answer tickets

## What you need

- PHP 8.4.1 or newer with `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl` and `pdo_mysql`
- MySQL 8 or MariaDB, with an empty database
- Composer 2, and Node.js 20.19 or newer to build the pages
- A web server whose root is the folder `public`, and a certificate for https
- Cron

On Ubuntu or Debian the PHP part is `php8.4-fpm php8.4-cli php8.4-curl php8.4-xml php8.4-gd php8.4-intl php8.4-mbstring php8.4-mysql php8.4-zip`.

`php -v` must show 8.4.1 or newer: Composer and the build of the pages use that command. If it shows an older one, run `sudo update-alternatives --config php`.

## Install

Run everything as the user that runs the website, not as root.

```bash
git clone <address of this repository> billing
cd billing
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan billing:install
```

`billing:install` checks the server, asks for the address and the database, writes `.env`, makes the tables and the first administrator, and shows the cron line.

1. **Cron.** Add the line that the installer shows. It is the only one needed: it sends the mail, makes renewal invoices, reminds, suspends, and tries failed orders again. When `php` is an older version, write `php8.4`.

    ```cron
    * * * * * cd /path/to/billing && php artisan schedule:run >/dev/null 2>&1
    ```

2. **Web server.** For nginx:

    ```nginx
    server {
        listen 443 ssl;
        server_name billing.example.com;
        root /path/to/billing/public;
        index index.php;
        client_max_body_size 25m;
        # ssl_certificate and ssl_certificate_key

        location / { try_files $uri $uri/ /index.php?$query_string; }
        location ~ ^/index\.php$ {
            fastcgi_pass unix:/run/php/php8.4-fpm.sock;
            fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
            include fastcgi_params;
        }
        location ~ /\.(?!well-known) { deny all; }
    }
    ```

    For Apache, `public/.htaccess` is enough when `AllowOverride All` and `mod_rewrite` are on.

3. **Mail.** Fill in the `MAIL_` lines in `.env` with `MAIL_MAILER=smtp`. Until then mail only goes to `storage/logs`.

4. **Log in** with the administrator. Staff must turn on two-factor authentication before the admin pages open.

Keep a copy of `.env` in a safe place. Without its `APP_KEY` the saved passwords of servers, payment accounts and registrars cannot be read.

## Demo

On a test system (`APP_ENV=local`) this fills the shop with plans, customers, orders and invoices:

```bash
php artisan db:seed --class=DemoSeeder
```

| Log in as     | Email                | Password   |
| ------------- | -------------------- | ---------- |
| Administrator | `admin@demo.test`    | `password` |
| Customer      | `client@demo.test`   | `password` |
| New customer  | `new@demo.test`      | `password` |
| Reseller      | `reseller@demo.test` | `password` |

Log in at `/login`; the administrator then goes to `/admin`. Everybody can read these passwords, so never use the demo accounts on a real shop. The seeder does not run in production.

The two demo servers do not exist, so an order in the demo is paid but gets no hosting. To try that too:

1. Connect your own dPanel (see below).
2. Turn off both demo servers.
3. Open a plan, set its limits here instead of choosing a package, and tick your dPanel.
4. Order that plan as `new@demo.test`.

## First settings

1. **Settings**: your company, logo, currencies and tax.
2. **Servers**: see below.
3. **Plans**: the limits, the servers and the prices.
4. **Settings → Payments**: turn on a way to pay and fill in its account. See [From order to hosting](#from-order-to-hosting) for who approves a payment.
5. **Domain prices**, when you sell domains.

Try it first with the sandbox of the payment account and an order of your own.

### From order to hosting

1. The customer orders, with or without a domain. A domain can be added in dPanel later.
2. The customer pays.
3. The payment is approved:

    | Payment            | Who approves it                                                   |
    | ------------------ | ----------------------------------------------------------------- |
    | SSLCommerz, PayPal | Nobody has to: it is checked with them                            |
    | By hand            | You, on the invoice in the admin pages                            |
    | By hand, automatic | Nobody: it counts as soon as the customer enters a transaction ID |

4. The account is made on the server within seconds, also without cron. The order page shows when it is ready, and **Log in** opens dPanel without a password.

**Approve by itself** is off until you turn it on, under **Settings → Payments → Manual payment**. Nobody checks first that the money arrived, so a false transaction ID also gets hosting; you get a message for each one. Orders with a domain always wait for you, because a registrar does not give the money back.

dPanel allows one account for each email. When a customer buys more hosting on the same server, the new account gets an address like `name+h12@example.com`. The customer does not need to know it: they log in from here.

### One package, gifts and references

All of this is under **Settings → Selling**.

- **One package of each type.** The type is the category of the plan. Who wants more space or bandwidth upgrades; an unpaid order counts too. This also counts for the customers of a reseller.
- **For someone else.** In the checkout a customer can choose **For someone else** and give a name and an email. When it is paid, that person gets the hosting and an email; an account is made if they have none. The buyer cannot open it, and the next invoices go to the new owner. A domain cannot be in the same order.
- **References.** With a reward above 0% each customer has a link under **References**. When somebody registers with it within 30 days and pays a first order, the customer gets that part of it as credit, without tax. A full refund takes the credit back, as far as it is not used.

### Usage graph

The page of a hosting shows its disk and bandwidth for the last 30 or 90 days. dPanel only tells what is used now, so the graph starts on the day you install this version: cron writes the figures down every six hours, and so does opening the page. Virtual servers have no graph.

### Resellers

1. Open a customer under **All customers**, enter a discount in the **Reseller** card and choose **Make reseller**.
2. The customer now has a **Reseller** part in the menu. There they add their own customers, who get an email to choose a password.
3. The reseller orders hosting for a customer, up to ten packages at once, at the shop price less the discount. The invoice and the renewals go to the reseller. With enough credit it is paid at once; you add credit on the customer page.
4. The reseller can open the control panel of the hosting, set a selling price, upgrade, suspend and close it.

The customer logs in to their own account, sees the hosting and the selling price, and never what the reseller pays. They pay the reseller, not you. When the reseller does not pay a renewal, the hosting is suspended like any other.

Resellers sell hosting only: no domains and no virtual servers. The customer sees the name of your shop, next to that of the reseller.

### Connect a dPanel server

In `.env` on the dPanel server:

```env
WHMCS_API_CLIENT_ID=billing
WHMCS_API_SECRET=<output of: openssl rand -hex 32>
WHMCS_ALLOWED_IPS=<IP address of this system>
WHMCS_ALLOWED_DOMAINS=billing.example.com
```

`WHMCS_ALLOWED_DOMAINS` is the host name of this system, without `https://`. When both run on the same machine, use `WHMCS_ALLOWED_IPS=127.0.0.1,::1`.

Run `php artisan config:cache` there. Then add the server here, under **Servers**, with the address of dPanel and the same ID and secret. That is enough to sell hosting.

The API token is optional. With one that a dPanel administrator made, you also see the load of the server, can edit DNS records and can move hosting between servers. The form says what the token must be allowed to do.

The limits of a plan go from here to dPanel, which shows them but does not let anyone change them. This needs a dPanel whose billing API has `save_plan`. On an older one, make the package in dPanel, press **Sync packages** on the server page, and choose that package in the plan.

### Remove a server

Open the server and press **Remove**. Move its hosting to another server there first. Was it added by mistake, or is it gone? Then type its name at the bottom of that page: its hosting is closed here and its unpaid orders are cancelled, without asking the server.

### Connect a Proxmox server

Add it with an API token. On its page, add the packages, the IP addresses and the cloud-init templates that customers can choose.

## Update

Make a copy of the database and `.env` first.

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan billing:install
php artisan up
```

## Commands

| Command                         | What it does                                                             |
| ------------------------------- | ------------------------------------------------------------------------ |
| `billing:install`               | Sets up a new server, or finishes an update                              |
| `billing:admin you@example.com` | Makes an administrator, also when nobody can log in any more             |
| `billing:sync-packages`         | Sends the limits of plans to the dPanel servers and reads their packages |
| `schedule:list`                 | Shows what cron runs, and when                                           |

## When something is wrong

- **An order is paid but there is no hosting**: the account is made right after the payment, and cron tries again when that did not work. Open the hosting in the admin pages to see why.
- **No mail, renewal invoices or reminders**: cron does not run. Try `php artisan schedule:run` by hand.
- **dPanel answers "Source IP is not allowed"**: the address in `WHMCS_ALLOWED_IPS` is not the one that this server uses to go out.
- **Letters are not joined in the PDF of an invoice** (Bangla, Hindi, Arabic): use **Print** on the invoice and save it as PDF there.
- The rest is in `storage/logs/laravel.log`.

## Develop

```bash
composer setup
composer dev
composer test && npm run check && npm run types:check
```

The tests need the SQLite extension of PHP.

## License

Free to use, also for a business and under your own brand. Selling or passing on the software itself needs permission. See [LICENSE](LICENSE).
