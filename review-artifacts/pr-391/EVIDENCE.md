# Payment modal visual review

Disposable local review of the integrated staging candidate. Live staging was not changed. No payment was submitted.

- Core candidate: `bd7b7e6afbb01871de95ec2e61a483d2f989ffe7`
- SaaS candidate: `bd812a30edaa18b2256c50b44f49ea7a6958197b`
- Review shop: disposable local shop with example.test customer data
- Payment counts after review: receipts 0, capture attempts 0, gateway attempts 0, ledger entries 0

Phone layout measurement, not the uncropped capture canvas, is the alignment evidence. At 320, 375, 390, and 430 CSS pixels the payment card left edge is 0 and its width equals the viewport. From 640 CSS pixels the 704px card is centered. No horizontal overflow was measured.

| File | View |
| --- | --- |
| pay-invoice-desktop-light.png | Pay invoice, desktop, light |
| pay-invoice-desktop-dark.png | Pay invoice, desktop, dark |
| collect-deposit-desktop-light.png | Collect deposit, desktop, light |
| collect-deposit-desktop-light-controls.png | Collect deposit, desktop, light, Take control after modal scroll |
| collect-deposit-desktop-dark.png | Collect deposit, desktop, dark |
| pay-invoice-390-light.png | Pay invoice, 390px phone, light, sandbox helper |
| pay-invoice-390-dark.png | Pay invoice, 390px phone, dark, sandbox helper |
| collect-deposit-390-light.png | Collect deposit, 390px phone, light, sandbox helper |
| collect-deposit-390-dark.png | Collect deposit, 390px phone, dark, sandbox helper |
| amount-rejection-desktop-light.png | Amount rejection, desktop, light |
| amount-rejection-390-light.png | Amount rejection, 390px phone, light |
| amount-rejection-390-dark.png | Amount rejection, 390px phone, dark |
| pay-invoice-320-light.png | Pay invoice, 320px phone, light |
| pay-invoice-430-light.png | Pay invoice, 430px phone, light |
| pay-invoice-landscape-light.png | Pay invoice, landscape, light |
| pay-invoice-keyboard-height-light.png | Pay invoice, reduced keyboard-height viewport, light |
