// ব্রাউজার ট্যাবের শিরোনাম: "পেজ | কোম্পানি"
const state = { page: null, company: '' }

export function setTitle(next) {
  Object.assign(state, next)
  document.title = [state.page, state.company].filter(Boolean).join(' | ')
}

export const pageTitle = () => state.page || ''
