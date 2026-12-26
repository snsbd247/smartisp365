import dayjs from 'dayjs'

/** ফিল্টারের from / to থেকে RangePicker এর value */
export const rangeOf = (f) => (f.from && f.to ? [dayjs(f.from), dayjs(f.to)] : null)
