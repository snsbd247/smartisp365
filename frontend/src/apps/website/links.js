export const tel = (number) => `tel:${number.replace(/[^\d+]/g, '')}`

// 01… নম্বরের আগে দেশের কোড ছাড়া WhatsApp চেনে না
export const whatsappLink = (number) => `https://wa.me/${number.replace(/\D/g, '').replace(/^0(?=1\d{9}$)/, '880')}`
