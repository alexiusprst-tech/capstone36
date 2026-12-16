export function evaluatePasswordPolicy(password = '', currentPassword = '', confirmation = '') {
  const pw = String(password || '');
  const cur = String(currentPassword || '');
  const conf = String(confirmation || '');

  const rules = [
    { key: 'minLength', label: 'Minimal 8 karakter', met: pw.length >= 8 },
    { key: 'uppercase', label: 'Minimal 1 huruf kapital (A–Z)', met: /[A-Z]/.test(pw) },
    { key: 'lowercase', label: 'Minimal 1 huruf kecil (a–z)', met: /[a-z]/.test(pw) },
    { key: 'number', label: 'Minimal 1 angka (0–9)', met: /\d/.test(pw) },
    { key: 'symbol', label: 'Minimal 1 simbol / karakter khusus (!@#$%^&*_-)', met: /[^A-Za-z0-9\s]/.test(pw) },
    { key: 'different', label: 'Berbeda dari kata sandi saat ini', met: pw.length > 0 && pw !== cur },
    { key: 'matches', label: 'Konfirmasi kata sandi baru sama persis', met: conf.length > 0 && pw === conf },
  ];

  return {
    rules,
    allMet: rules.every((rule) => rule.met),
  };
}
