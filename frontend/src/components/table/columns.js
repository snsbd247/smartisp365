/** কলামের নাম (লুকানো কলাম মনে রাখার জন্য) */
export const columnKey = (c) => c.key ?? [].concat(c.dataIndex ?? String(c.title)).join('.')

/** অ্যাকশন বা শিরোনাম ছাড়া (বাটনের) কলাম: লুকানো যায় না, কাগজেও আসে না */
export const isButtons = (c) => c.key === 'actions' || !c.title

/** /studio/customers/12/files → studio/customers/#/files : একই ধরনের তালিকার একই নাম */
export const tableId = (url) => url.split('?')[0].replace(/^\//, '').replace(/\d+/g, '#')

export const activeFilters = (filters) => Object.fromEntries(Object.entries(filters ?? {}).filter(([, v]) => v !== undefined && v !== null && v !== ''))
