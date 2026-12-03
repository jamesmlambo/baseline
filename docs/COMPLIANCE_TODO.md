# Compliance — items to verify (NOT legal advice)

Each item needs confirmation from a qualified South African legal or tax adviser before launch (PRIV-04). Nothing here is hard-coded as a rule.

| Area | What to verify | Build approach until then |
|---|---|---|
| Staff push alerts (NOTIF-02) | Whether staff consent/notice wording is needed for alerts on personal phones; push services (Google, Apple, Mozilla) as operators | Opt-in per device by the staff member; short texts with no guest names or numbers; encrypted payloads; device can be switched off any time and is forgotten when the browser drops it. |
| Guest register | Which fields are legally required (incl. ID/passport for foreign guests) and how long to keep them | Configurable register fields (REC-04). No automatic deletion. |
| POPIA | Lawful basis, privacy notice wording, information officer, data-subject requests | Privacy Policy page written for Lodge@Nyala on 30 Nov 2026 from what the system actually does (data collected, purposes, sharing incl. servers outside South Africa, security, rights, Information Regulator); needs adviser review, and the Information Officer still needs to be named. Consent records. Access logging (incl. refused access). Guest data export and anonymisation tools on the guest profile (M13). |
| POPIA vs tax records | Whether names on issued invoices/receipts must be kept after a deletion request, and for how long | Anonymisation leaves issued financial documents unchanged (immutable). |
| Quotation contacts | How long to keep the email and phone of people who asked for a quote but never booked | Stored encrypted on the quotation. Not yet covered by guest anonymisation or `privacy:retention` (quotes are not linked to a guest profile). |
| Email history | How long to keep the record of which address each invoice, quotation or receipt was emailed to | Stored encrypted in `document_deliveries`. Not yet covered by guest anonymisation or `privacy:retention`. |
| Copies of sent emails | How long to keep the copies of sent emails (addresses and contents) in the Emails section | Stored encrypted in `sent_emails`, viewable by Owner, Manager and Administrator. Kept indefinitely; not yet covered by guest anonymisation or `privacy:retention`. Sign-in and password emails are kept without contents. |
| ID numbers at booking | Whether asking every guest for an ID or passport number when booking (client requirement, 30 Nov 2026) is justified under POPIA (minimality), and how long to keep it | Required on online, reception and quotation bookings; stored encrypted on the guest profile, hidden from lists, never printed on documents or written to the audit log; included in the guest data export and cleared by anonymisation. |
| Audit log | How long the audit log (who changed what) must be kept | Kept indefinitely; anonymisation redacts the guest's entries. |
| PAIA | Whether a PAIA manual is needed and where to publish it | Placeholder page if required. |
| VAT / tax invoices | Whether the business is VAT-registered; tax-invoice field rules | Tax lines only shown when configured (PAY-02). |
| Biometric information | Lawful basis for Hikvision face/fingerprint use; employee notice; PIN/card alternative | Templates stay on the device. Only punch events are imported (DEC-07). |
| Labour / attendance records | Retention period and employee access rights | Configurable retention. Staff see their own records. |
| Working days and rest days | Weekly rest days, Sunday and public-holiday work and pay rules for staff who also work weekends | The roster allows any day of the week and does not enforce rest days or count hours. The DEMO weekend staff are rostered seven days a week, for illustration only. |
| Tourism grading | Valid TGCSA grading evidence | Stars hidden until evidence is uploaded (WEB-07). |
| Payment security | PCI scope with the chosen gateway | Hosted payment pages only; no card data stored (PAY-09). |
| Marketing messages | Consent rules for WhatsApp/SMS/email marketing | Marketing consent is separate and optional (OBK-03, MSG-04). |
| Retention periods | Per data type (PEND-11) | `retention.*` settings, legal holds and `php artisan privacy:retention` preview (M13). Enforcement switched off; nothing changed or deleted until approved. |
| Backups | Where off-site backups may be stored (POPIA cross-border transfer if outside South Africa) | Encrypted backups; off-site disk chosen at go-live (docs/BACKUP_RESTORE.md). |
| Employee personal information | POPIA basis and notice for staff birthdays, home addresses and photos; who may see them | Birthday and address encrypted; photos private (employee and management only); staff edit their own and a manager approves. |
| Work activity tracking | Staff notice/consent for recording "What I Am Doing", retention period, use in performance management | Self-recorded only, server times, never used as attendance; no retention period set yet (PEND). |
| Email Centre AI assistant (MAIL-06) | POPIA cross-border transfer: guest email text is sent to Anthropic (outside South Africa) when staff use the assistant. Privacy notice wording must say so before it is switched on; confirm the provider's data terms are acceptable | Off by default. Only the conversation's text is sent, with long numbers (ID, card, bank, phone) removed and no attachments; nothing is stored by the app except the result and token counts. A note about this is shown next to the switch. |
| Employee ID numbers | POPIA basis for collecting staff ID/passport numbers, next of kin and personal email; retention after employment ends | Encrypted at rest, including changes awaiting approval; never in the audit log; seen only by the person and management. |

## Staff messages (MSG-07, 3 Dec 2026) — PENDING CLIENT DECISION

- Private staff messages (and their PDF/picture attachments) are kept with no time limit; text encrypted at rest, attachments in private storage; readable only by the two people. Decide a retention period (POPIA: keep no longer than needed) and whether the owner may access messages in an investigation (would need a staff policy and notice). Until decided, nobody else can read them in the app.
