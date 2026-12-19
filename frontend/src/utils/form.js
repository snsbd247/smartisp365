// Select/DatePicker খালি করলে undefined হয়, আর JSON এ undefined বাদ যায়; null না পাঠালে পরিবর্তনটা হারায়
export const withNulls = (values) => Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === undefined || v === '' ? null : v]))
