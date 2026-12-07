<p align="center"><img src="assets/cover.svg" alt="RentRoll" width="100%"></p>

# RentRoll: Rent, Tenant & Payment Tracker (PHP 8)

Landlords, PG owners and small property managers usually track rent in a notebook or WhatsApp chats, and lose count of who paid, who paid half and who is two months behind. **RentRoll keeps a proper ledger for every tenant** and tells you at a glance who owes what.

## Features

- 🏠 **Tenants & units**: rent, deposit, due day, move-in date
- 🔁 **Automatic monthly rent**: a charge is created for every tenant each month (idempotent, safe to run any time)
- 💰 **Record payments**: UPI, cash, bank transfer, cheque; **part payments and advances** handled correctly
- 📒 **Running balance** per tenant = total charges − total payments
- 🚦 **Status pills**: Paid, due this month, or seriously overdue (more than one month)
- 💬 **One-click WhatsApp reminder** with the exact pending amount pre-filled
- 📊 **Dashboard**: collected this month vs expected, total outstanding, overdue count, deposits held
- 🇮🇳 Indian number formatting (₹1,35,500) and ordinal due dates (1st, 5th, 10th)
- 🛡️ CSRF protection, prepared statements, input validation, foreign keys

## Run it locally

```bash
git clone https://github.com/anu7478/rentroll.git
cd rentroll
php -S localhost:8080 -t public
```

Open http://localhost:8080. A demo property with 5 tenants and 3 months of payment history is created on first run.

## Data model

```
tenants   (id, name, phone, unit, rent, deposit, due_day, moved_in, active)
charges   (tenant_id, month, amount)     UNIQUE(tenant_id, month)
payments  (tenant_id, amount, method, paid_on, note)
```

Keeping **charges** and **payments** in separate tables (instead of a single "paid" flag) is what makes part payments, advances and late fees easy to support.

## Project structure

```
src/app.php         schema, rent generation, ledger, payments, helpers
public/index.php    dashboard, tenant table, payment & tenant dialogs
public/style.css    responsive styles
```

## Tech stack

PHP 8.1+ · PDO (SQLite / MySQL) · HTML `<dialog>` · WhatsApp click-to-chat · CSS Grid

## Roadmap

- [ ] Monthly PDF rent receipts
- [ ] Electricity / maintenance charges per unit
- [ ] Tenant self-service portal with UPI payment link

---

Built by **Annapurna Kumari**, freelance PHP & Flutter developer. Need software for your property, hostel or PG business? [Let's talk on LinkedIn](https://www.linkedin.com/in/annapurna-kumari-ba36a8297/).
