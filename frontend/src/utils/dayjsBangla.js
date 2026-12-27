import dayjs from 'dayjs'
import 'dayjs/locale/bn'
import 'dayjs/locale/bn-bd'
import { isBangla, period } from './bangla'

// dayjs(...).format('DD-MM-YYYY hh:mm A') → বাংলায় "27-12-2026, বিকাল 03:04"
dayjs.extend((_, Dayjs) => {
  const format = Dayjs.prototype.format
  Dayjs.prototype.format = function (pattern) {
    if (!pattern?.endsWith(' A') || !isBangla()) return format.call(this, pattern)
    return format.call(this, pattern.replace(/^(.*? )?(hh:mm(?::ss)?) A$/, (_m, date, time) => `${date ? `${date.trim()}, ` : ''}[${period(this.hour())}] ${time}`))
  }
})
