import assert from 'node:assert/strict';
import test from 'node:test';
import { billOn, dayIn, nextBookNumber, owed, receiptNumber } from '../../resources/js/offline/fees.js';

const day = '2027-01-01';
const student = { id: 7, bills: [{ id: 1, due: [1000, 1050, 1100] }, { id: 2, due: [500.5] }] };
const pay = (amount, invoice_ids, more = {}) => ({ student_id: 7, amount, invoice_ids, day, ...more });
const left = (payments, on = day) => owed(student, payments, day, on).map(bill => [bill.id, bill.owed]);

test('a voucher follows the late fine of the day, and keeps the last known one', () => {
    assert.equal(billOn(student.bills[0], day, '2027-01-02'), 105000);
    assert.equal(billOn(student.bills[0], day, '2027-01-09'), 110000);
    assert.deepEqual(left([], '2027-01-03'), [[1, 110000], [2, 50050]]);
});

test('payments come off the oldest voucher first', () => {
    assert.deepEqual(left([pay(400, [1])]), [[1, 60000], [2, 50050]]);
    assert.deepEqual(left([pay(1200, [1, 2])]), [[2, 30050]]);
    assert.deepEqual(left([pay(400, [1]), pay(1100.5, [1, 2])]), []);
});

test('a voucher paid in full gets no late fine on a later day', () => {
    assert.deepEqual(left([pay(1000, [1])], '2027-01-03'), [[2, 50050]]);
    assert.deepEqual(left([pay(400, [1])], '2027-01-03'), [[1, 70000], [2, 50050]]);
});

test('cancelled payments and those of other students do not count', () => {
    assert.deepEqual(left([pay(1000, [1], { cancelled: 'Typed twice' }), pay(1000, [1], { student_id: 8 })]), [[1, 100000], [2, 50050]]);
});

test('numbers and days', () => {
    assert.equal(receiptNumber(3, 7), 'OFF3-0007');
    assert.equal(nextBookNumber([], 512), 512);
    assert.equal(nextBookNumber([], null), null);
    assert.equal(nextBookNumber([{ number: 2, book_number: 514 }, { number: 3, book_number: null }, { number: 1, book_number: 512 }], 512), 515);
    assert.equal(dayIn('Asia/Karachi', new Date('2026-12-31T20:00:00Z')), '2027-01-01');
});
