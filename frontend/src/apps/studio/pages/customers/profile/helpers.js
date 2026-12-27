import dayjs from 'dayjs'

// আজ থেকে কত দিন বাকি (০ = আজ, ঋণাত্মক = পার হয়েছে)
export const daysLeft = (value) => dayjs(value).startOf('day').diff(dayjs().startOf('day'), 'day')

export const whatsapp = (mobile) => `https://wa.me/88${mobile}`

// যে কানেকশনের তথ্য আগে দেখাবে: চালু থাকলে সেটা, না হলে প্রথমটা
export const mainService = (services) => services.find((s) => s.status === 'active') ?? services[0]
