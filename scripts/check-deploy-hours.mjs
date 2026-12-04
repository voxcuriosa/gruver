/**
 * Tidssperre for commit/push/deploy: blokkerer i vanlig arbeidstid
 * (mandag–fredag kl. 08:00–15:30 Europe/Oslo) med mindre
 * ALLOW_WORK_HOURS_DEPLOY=1 er satt eksplisitt.
 */

if (process.env.ALLOW_WORK_HOURS_DEPLOY === '1' || process.env.ALLOW_WORK_HOURS_DEPLOY === 'true') {
  console.log('Tidssperre overstyrt via ALLOW_WORK_HOURS_DEPLOY.');
  process.exit(0);
}

const parts = new Intl.DateTimeFormat('en-GB', {
  timeZone: 'Europe/Oslo',
  weekday: 'short',
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
}).formatToParts(new Date());

const get = (type) => parts.find((p) => p.type === type)?.value ?? '';
const weekday = get('weekday'); // Mon, Tue, Wed, Thu, Fri, Sat, Sun
const hour = Number(get('hour'));
const minute = Number(get('minute'));
const totalMinutes = hour * 60 + minute;

const isWeekday = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'].includes(weekday);
const inWorkHours = totalMinutes >= 8 * 60 && totalMinutes <= 15 * 60 + 30;

if (isWeekday && inWorkHours) {
  const hh = String(hour).padStart(2, '0');
  const mm = String(minute).padStart(2, '0');
  console.error(
    `Tidssperre: Handling blokkert i arbeidstiden (man-fre 08:00-15:30 Europe/Oslo). Nå er kl. ${hh}:${mm} (${weekday}). Sett ALLOW_WORK_HOURS_DEPLOY=1 for å overstyre.`
  );
  process.exit(1);
}

console.log(`Tidssperre OK (${weekday} ${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')} Europe/Oslo).`);
