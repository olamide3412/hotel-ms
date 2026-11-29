# Feature Breakdown & User Stories

Format: `As a [role], I want to [action], so that [outcome].` Grouped by module, phase-tagged as in `requirements.md`.

## Front Desk / PMS

- [P1] As a Front Desk Officer, I want to see a room status grid at a glance, so I know what's available, occupied, or dirty.
- [P1] As a Front Desk Officer, I want to create a reservation for a walk-in guest in under a minute, so I don't keep them waiting at the counter.
- [P1] As a Front Desk Officer, I want to search guest history by phone number, so I can recognize a returning guest and apply loyalty/preferences.
- [P1] As a Front Desk Officer, I want to check in a guest and capture their ID, so the hotel is compliant with guest registration norms.
- [P1] As a Front Desk Officer, I want the system to prevent me from double-booking the same room for overlapping dates, so we don't have a front-desk conflict at check-in.
- [P1] As a Manager, I want to see who checked in/out and when, with an audit trail, so I can resolve disputes.
- [P2] As a Front Desk Officer, I want to move a guest to a different room mid-stay and have the folio adjust automatically, so billing stays accurate.

## Billing & Folio

- [P1] As a Front Desk Officer, I want all charges (room, restaurant, bar) to appear on one guest folio, so checkout is a single settlement.
- [P1] As a Cashier, I want to accept cash, bank transfer, POS terminal, or online payment against a folio, so I can match how the guest wants to pay.
- [P1] As an Accountant, I want VAT, service charge, and any state consumption tax itemized separately on the invoice, so it's compliant and transparent.
- [P1] As a Manager, I want void/discount actions to require a reason and be logged, so I can spot abuse.
- [P2] As a Front Desk Officer, I want to split a folio between a company account and the guest's personal payment, so corporate bookings settle correctly.

## POS (Restaurant & Bar)

- [P1] As a Waiter/Cashier, I want to open a table, add items, and send the order to the kitchen with one tap, so service is fast.
- [P1] As a Cashier, I want to bill a restaurant order directly to a guest's room, so the guest doesn't need to carry cash to dinner.
- [P1] As a Bar Manager, I want to mark an item unavailable ("86'd") instantly, so the floor staff stop ordering it.
- [P1] As a Cashier, I want to split a bill by item or by number of guests, so group dining settles fairly.
- [P2] As a Waiter, I want to add item modifiers (e.g., "no pepper"), so kitchen prep is accurate.

## Kitchen (KDS)

- [P1] As Kitchen Staff, I want to see new orders appear instantly on a screen, so I don't rely on paper tickets.
- [P1] As Kitchen Staff, I want to mark an item "preparing" then "ready", so front-of-house knows when to collect it.
- [P1] As Kitchen Staff, I want tickets that are taking too long to visibly flag, so nothing gets forgotten during a rush.
- [P1] As Kitchen Staff, I want the ticket screen to keep working (via refresh/polling) if the network blips, so service doesn't stop.

## Housekeeping

- [P1] As a Housekeeping Supervisor, I want a task auto-created the moment a room is checked out, so cleaning starts without a phone call.
- [P1] As a Housekeeper, I want to see my assigned rooms on my phone, so I know my task list for the day.
- [P1] As a Supervisor, I want to inspect and sign off a room before it returns to "Available", so quality is controlled.
- [P1] As Front Desk, I want a maintenance issue (e.g., broken AC) to be flaggable from the room view, so it reaches maintenance without a separate system.

## Inventory & Procurement

- [P1] As a Store Officer, I want to record stock received against a purchase order, so on-hand quantities stay accurate.
- [P1] As a Store Officer, I want to be alerted when an item drops below its reorder level, so I never run out mid-service.
- [P1] As a Store Officer, I want to log wastage with a reason, so shrinkage is visible in reporting, not hidden.
- [P2] As a Store Officer, I want a sold POS item to automatically deduct its recipe ingredients from stock, so I don't do manual counts every day.

## Staff / HR

- [P1] As an HR Officer, I want to maintain a staff directory by department, so I always know who works where.
- [P1] As an HR Officer, I want to record leave requests and approvals, so staff absences are tracked formally.
- [P1] As a Manager, I want to assign staff to shifts, so coverage is planned in advance.

## Attendance & Payroll

- [P1] As a Supervisor, I want to record clock-in/out for my team, so attendance is documented even without biometric hardware.
- [P1] As an HR Officer, I want a lateness/absence report by staff and department, so I can address patterns.
- [P2] As an Accountant, I want to run monthly payroll that automatically applies current PAYE and pension rules, so payslips are correct without manual tax calculation.
- [P2] As an Accountant, I want to generate a PDF payslip per employee, so staff have a formal record.

## Reporting

- [P1] As a Manager, I want a daily revenue report split by room/F&B/other, so I know where money is coming from.
- [P1] As a Manager, I want occupancy %, ADR, and RevPAR for any date range, so I can judge performance against targets.
- [P1] As an Accountant, I want to log expenses by category, so I can compare against revenue.
- [P1] As a Manager, I want to export any report to Excel or PDF, so I can share it outside the system (e.g., with hotel owners/investors).

## Admin / Settings

- [P1] As a Super Admin, I want to manage multiple hotel properties from one account, so I can oversee a small chain/group.
- [P1] As a Manager, I want to configure VAT/service charge/state tax rates for my property, so billing matches local law and policy.
- [P1] As a Manager, I want to configure which payment gateway (Paystack/Flutterwave) is active, so online payments work.
- [P1] As a Super Admin, I want granular role/permission control, so I can restrict who sees financial reports vs. who can just take POS orders.

## Guest Portal (P2)

- [P2] As a prospective guest, I want to check room availability and book online with a deposit, so I don't need to call the hotel.
- [P2] As a guest, I want to receive an SMS confirmation of my booking, so I have proof of reservation.
- [P2] As a guest, I want to view my own folio during my stay, so I can track my spending.
