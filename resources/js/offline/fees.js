// The sums of the offline fee counter. Nothing here touches the page or the database, so tests/js can check it.

export const cents = amount => Math.round(Number(amount) * 100);

/** The date at the school, as 2027-01-31, whatever this computer's own time zone is. */
export const dayIn = (timezone, now = new Date()) =>
    new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);

export const daysBetween = (from, to) => Math.round((Date.parse(to) - Date.parse(from)) / 86400000);

/** What a voucher comes to on a day. The site worked out the late fine of each coming day. */
export const billOn = (bill, packDay, day) => cents(bill.due[Math.min(Math.max(daysBetween(packDay, day), 0), bill.due.length - 1)]);

/**
 * What a student still owes on a day, oldest voucher first, once the payments this computer took are off.
 * Payments fill the vouchers in order, as GroupPayment does on the site.
 */
export function owed(student, payments, packDay, day) {
    const paid = {}, settled = new Set();

    for (const payment of payments) {
        if (payment.cancelled || payment.student_id !== student.id) continue;
        let left = cents(payment.amount);
        for (const id of payment.invoice_ids) {
            const bill = student.bills.find(bill => bill.id === id);
            if (!bill || settled.has(id)) continue;
            const due = billOn(bill, packDay, payment.day) - (paid[id] ?? 0);
            const used = Math.min(left, due);
            paid[id] = (paid[id] ?? 0) + used;
            left -= used;
            // A voucher paid in full gets no more late fine.
            if (used >= due) settled.add(id);
        }
    }

    return student.bills.filter(bill => !settled.has(bill.id))
        .map(bill => ({ ...bill, owed: Math.max(0, billOn(bill, packDay, day) - (paid[bill.id] ?? 0)) }))
        .filter(bill => bill.owed > 0);
}

/** OfflineCounter::receiptNumber builds the same. */
export const receiptNumber = (counterId, number) => `OFF${counterId}-${String(number).padStart(4, '0')}`;

/** The next number of the paper receipt book: after the last one written here, or else what the site said. */
export function nextBookNumber(payments, fromSite) {
    const last = payments.filter(payment => payment.book_number).sort((a, b) => a.number - b.number).at(-1);
    return last ? last.book_number + 1 : fromSite ?? null;
}

export const money = (currency, amount) =>
    `${currency} ${(amount / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
