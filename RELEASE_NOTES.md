# Report an Issue - Customer Product Page Feedback — Release notes

_Only customer-relevant changes are listed. Internal refactoring, tests and housekeeping are omitted._

## 4.3.0

### New
- Page check. Every report in the back office has a "Check the page" button. It opens the product page from your server, tests the images on it and the links of the product description, and shows the result on the report: the answer of the page, how many images and links were tested, and the addresses that did not open. Only addresses of your own shop are requested; links to other sites are counted and left alone. The check never runs on its own and never because of something a visitor did
- Thank-you voucher (Settings, Notifications, off by default). When it is on and you set a report to Resolved with "E-mail the reporter" ticked, a second box adds a single-use voucher to that e-mail. You choose the discount (%) and how many days it is valid. The voucher is tied to the customer account when the address belongs to one, cannot be combined with other vouchers, does not apply to products that are already discounted, and is never announced on the shop, so nobody reports for a reward. One voucher per address in 30 days. If the e-mail cannot be sent, the voucher is deleted again. The code is noted on the report

### Improved
- The report table has four new columns (result, detail and time of the last page check; voucher code). The update adds them

## 4.2.1

### Improved
- The report button and dialog use the theme's own form styles: the trigger is a `btn btn-secondary`, the send button a `btn btn-primary`, and the fields `form-control` / `form-select`, so the dialog matches Classic, Hummingbird and their child themes. The module no longer sets its own accent colour, borders, fonts or focus ring; the dialog follows the theme's background colour
- Field messages are linked to their field (`aria-describedby`) and announced (`role="alert"`), and disappear as soon as the field is corrected. The message field declares its minimum length
- The optional e-mail field opens the e-mail keyboard on phones (`inputmode="email"`)
- Controls are at least 44 px high. The stylesheet and script are versioned, so the new look is served right after the update (compiled templates and the combined CSS/JS cache are cleared by the update)

## 4.2.0

### New
- Multistore support. In the back office the report list, the status counters, the Dashboard widget and the CSV export now cover the shops of the current shop context (a single shop, a shop group or All shops), with a Shop column when multistore is active. Before, only the default shop's reports were visible in the All shops context. Status changes, saving a report, bulk actions and deleting only work on reports of those shops
- The "issue resolved" e-mail to a reporter now uses the name and sender settings of the shop the report was filed on, and the product link in the list points to that shop
- A notice on the configuration page explains the All shops / shop group context

### Fixed
- Opening the configuration page in the All shops or shop group context no longer stores the default shop's back-office link as the fallback for every shop; the link is stored only in a single shop context
- Multistore: a report filed on one shop no longer turns the same visitor's report of the same product on another shop into a quiet duplicate, which kept that shop's merchant from being alerted. The duplicate check looks at the shop the report is filed on; a single-shop install is unchanged
