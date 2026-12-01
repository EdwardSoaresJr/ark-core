# ARK Core

Open-source shop management software for independent auto repair shops.

A repair shop has enough moving parts without its software getting in the way. A vehicle comes in with a concern. Someone needs to document it, inspect the vehicle, build an estimate, get approval, order parts, keep the technician moving, and close out the job. Meanwhile, the phone keeps ringing.

ARK brings that work together. Customers, vehicles, repair orders, inspections, estimates, scheduling, production, and reporting live in one system, with the history of each job close at hand.

ARK Core is free, open source, and self-hostable. You can run it on your own server. It's licensed under the GNU AGPL v3.

[Try the live demo](https://demo.arksms.com) · [Install ARK Core](#get-started) · [Documentation](docs/knowledge-base/README.md)

## See ARK at work

These are real screenshots from our public demo using fictional shop data. The demo runs on ARK Shop, so some hosted services shown in its interface are not available in a standalone Core installation. Customer messages, calls, and payments are disabled in the demo.

### Start with the whole shop

See what's happening today, then go straight to the work that needs attention.

![Shop dashboard](docs/images/ark-dashboard.png)

### Keep jobs moving

The Shop Board shows the vehicles in progress and helps the team keep track of what needs to happen next.

![Shop Board](docs/images/ark-job-board.png)

### Keep the job together

Document the concern, build the work, track labor and parts, and keep notes and approvals with the repair order.

![Repair order](docs/images/ark-repair-order.png)

### Show what you found

Use digital inspections to record findings and photos, with prior visit history available when you need it.

![Digital vehicle inspection](docs/images/ark-inspection.png)

### Turn findings into an estimate

Build estimates, present the work clearly, and record the customer's authorization before moving forward.

![Customer estimate](docs/images/ark-estimate-customer.png)

### Keep the conversation connected

The Communications workspace brings conversation history, internal staff notes, follow-ups, and customer and repair-order context into one place. In-app team collaboration is part of Core; sending customer texts and emails or operating hosted phone service requires ARK Shop.

![Communications workspace](docs/images/ark-communications.png)

## What you can run with Core

ARK Core includes the day-to-day shop tools: customer and vehicle records, VIN decoding, repair orders, parts and labor pricing, digital inspections, estimates and approvals, appointments, Shop Board, technician workflows, time clock, documents, reporting, and a ledger for payments you've already collected.

It also includes customer portal workflows, staff roles and permissions, internal notes and collaboration, follow-ups, and shop settings. You can track accounts receivable and use the Labor Matrix to set up labor pricing. The interface works on desktop and smaller screens.

Core does not include licensed labor-guide datasets. The AllData and ProDemand shortcuts use your own subscriptions; they don't provide licensed access through ARK.

## ARK Core and ARK Shop

ARK Core is the open-source application you can install and operate yourself. There is no required ARK Shop subscription.

ARK Shop is the commercial, managed offering built around Core. It provides hosted services and integrations such as customer texting and email delivery, hosted calling, in-app card capture, and parts-catalog access. Some managed services are still being developed, and ARK Shop is not yet open for general signup.

The public demo runs on ARK Shop with external communications and payments disabled. It is a way to explore the software, not a promise that every hosted feature is included in a standalone installation.

For the complete breakdown, see [Core versus Shop product boundaries](docs/PRODUCT_BOUNDARY.md).

## Get started

### Docker Compose

The easiest way to run ARK Core locally is with Docker Compose:

```bash
git clone https://github.com/EdwardSoaresJr/ark-core.git
cd ark-core
docker compose up -d --build
```

Then open http://localhost:8088/setup and follow the installer.

The Compose setup includes MySQL, Redis, the web application, queues, and the services the application needs. Persistent shop data includes the database, application storage, and installation secrets. Back up all three before moving hosts or upgrading.

For other installation options, see the [installation guide](docs/installation/README.md), [VPS instructions](docs/installation/vultr.md), and [portable state guide](docs/installation/portable-state.md).

### Run without Docker

ARK Core requires PHP 8.4.1+, Composer, Node.js/npm for frontend assets, and MySQL 8. Redis is required by the supplied Docker runtime. Check `composer.json` and the installation documentation for current requirements.

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure DB_* for an empty MySQL database, then:
php artisan serve
```

Open the application URL and complete `/setup`. Never commit your `.env` or real credentials.

## For developers

ARK Core uses a separate database for each shop; workstations and stations are part of a shop, not separate tenants. Financial totals are calculated on the server. API contracts for companion clients live in this repository, but the separate client applications are not included.

The repository includes migrations, tests, optional demonstration seed data, and configuration examples. Automated tests use isolated SQLite databases, not your application MySQL database.

```bash
composer test:parallel
composer test:serial
./scripts/test-fast.sh
```

See the [knowledge base](docs/knowledge-base/README.md), [engineering documentation](docs/engineering/), and [security reporting instructions](SECURITY.md).

## License and releases

ARK Core is licensed under AGPL-3.0-only. See `LICENSE`, `NOTICE`, and [TRADEMARKS.md](TRADEMARKS.md). ARK Shop is a separate commercial offering and is not licensed by the Core repository.

The first public release candidate is [v1.0.0-rc.1](https://github.com/EdwardSoaresJr/ark-core/releases/tag/v1.0.0-rc.1). The `main` branch continues to evolve; pin a tag or commit when you need a fixed version.

Copyright © 2026 Edward Soares Jr.
