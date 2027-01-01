import { withNulls } from '@/utils/form'

export const ACTIONS = ['authorize', 'deregister', 'vlan']
export const MAX_LINES = 30
export const MAX_CHARS = 200

// textarea এর লেখা → কমান্ডের লাইন (ফাঁকা লাইন বাদ; `;` ও `\r` সার্ভার নেয় না)
export const toLines = (text) =>
  String(text ?? '')
    .split('\n')
    .map((line) => line.replace(/[;\r]/g, '').trim())
    .filter(Boolean)

// ফর্ম খোলার সময়ের মান: সংরক্ষিত কমান্ড লাইনে লেখা হয়, পাসওয়ার্ড কখনো ফেরত আসে না
export const cliInitial = (device) => ({
  cli: { host: device.cli?.host, port: device.cli?.port ?? 23, user: device.cli?.user },
  cli_commands: Object.fromEntries(ACTIONS.map((a) => [a, (device.cli_commands?.[a] ?? []).join('\n')])),
})

// সব ঘর ফাঁকা থাকলে null — তখন সংরক্ষিত তথ্য মুছে যায়
export const cliBody = (cli) => {
  const out = withNulls({ host: cli?.host, port: cli?.port, user: cli?.user, password: cli?.password, enable: cli?.enable })
  return Object.values(out).some((v) => v !== null) ? out : null
}

export const commandsBody = (commands) => {
  const out = Object.fromEntries(ACTIONS.map((a) => [a, toLines(commands?.[a])]))
  return Object.values(out).some((lines) => lines.length) ? out : null
}
