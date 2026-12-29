export function todayWibDate(now = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(now);
  const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
  return `${map.year}-${map.month}-${map.day}`;
}

export function isInvoiceOverdue(dueDate, status, referenceDate = todayWibDate()) {
  if (!dueDate || status === 'Lunas') return false;
  const iso = String(dueDate).slice(0, 10);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return false;
  return iso < referenceDate;
}

export function isWithinDateRange(dateValue, startDate = '', endDate = '') {
  if (!startDate && !endDate) return true;
  const iso = String(dateValue || '').slice(0, 10);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return false;
  if (startDate && iso < startDate) return false;
  if (endDate && iso > endDate) return false;
  return true;
}

export function computeNetCashflow(cashIn, cashOut) {
  const inflow = Number(cashIn || 0);
  const outflow = Number(cashOut || 0);
  return {
    cashIn: inflow,
    cashOut: outflow,
    netCashflow: inflow - outflow,
  };
}
