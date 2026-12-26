const WIDTH = 200
const HEIGHT = 130

// গাছের মতো সাজানো: OLT/POP উপরে, তার নিচে ক্যাবল ধরে ধাপে ধাপে; বাচ্চাদের মাঝ বরাবর মা।
// root দিলে শুধু সেখান থেকে যা যা ধরা যায়। ফেরত { nodeId: { x, y } }
export function layout(nodes, cables, root) {
  const links = Object.fromEntries(nodes.map((n) => [n.id, []]))
  cables.forEach((c) => {
    if (!links[c.from_node_id] || !links[c.to_node_id]) return
    links[c.from_node_id].push(c.to_node_id)
    links[c.to_node_id].push(c.from_node_id)
  })
  const rank = { pop: 0, olt: 1 }
  const order = root ? nodes.filter((n) => n.id === root) : [...nodes].sort((a, b) => (rank[a.type] ?? 2) - (rank[b.type] ?? 2) || links[b.id].length - links[a.id].length)
  const seen = new Set()
  const place = {}
  let column = 0
  order.forEach((start) => {
    if (seen.has(start.id)) return
    // চওড়া ধরে গাছ বানানো, যাতে গোল লাইনেও সবচেয়ে ছোট রাস্তাটাই মা ঠিক করে
    const children = {}
    const depth = { [start.id]: 0 }
    const queue = [start.id]
    seen.add(start.id)
    for (let i = 0; i < queue.length; i++) {
      const id = queue[i]
      children[id] = []
      links[id].forEach((next) => {
        if (seen.has(next)) return
        seen.add(next)
        depth[next] = depth[id] + 1
        children[id].push(next)
        queue.push(next)
      })
    }
    // নিচ থেকে উপরে: পাতার জায়গা ক্রমে, মা বাচ্চাদের মাঝে
    const stack = [[start.id, false]]
    while (stack.length) {
      const [id, done] = stack.pop()
      const kids = children[id]
      if (!done && kids.length) {
        stack.push([id, true])
        for (let i = kids.length - 1; i >= 0; i--) stack.push([kids[i], false])
      } else place[id] = { x: kids.length ? (place[kids[0]].x + place[kids[kids.length - 1]].x) / 2 : WIDTH * column++, y: depth[id] * HEIGHT }
    }
  })
  return place
}
