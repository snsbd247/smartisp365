import { Children, cloneElement, Fragment, isValidElement } from 'react'
import { Button } from 'antd'

const flat = (node) =>
  Children.toArray(node).flatMap((c) => (isValidElement(c) && c.type === Fragment ? flat(c.props.children).map((x) => (isValidElement(x) ? cloneElement(x, { key: `${c.key}${x.key}` }) : x)) : [c]))

/** toolbar এর ঘরগুলো আলাদা করে: fields ফিল্টারের কার্ডে যায়, buttons (যেমন "নতুন প্রোডাক্ট") তালিকার উপরে */
export function splitToolbar(toolbar) {
  const parts = flat(toolbar)
  const isButton = (x) => isValidElement(x) && x.type === Button
  return { fields: parts.filter((x) => !isButton(x)), buttons: parts.filter(isButton) }
}
