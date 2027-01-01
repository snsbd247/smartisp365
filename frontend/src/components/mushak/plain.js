// মূসক ছকে টাকার লেখা: সবসময় দুই দশমিক, ইংরেজি অঙ্ক (সরকারি ছকের নিয়ম)
export const plain = (n) => Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
