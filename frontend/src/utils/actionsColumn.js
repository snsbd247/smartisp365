/** শেষ কলাম: ছোট স্ক্রিনে পাশে সরালেও ডানে আটকে থাকে। render(row) = <RowActions … /> */
export const actionsColumn = (t, render) => ({ title: t('common.actions'), key: 'actions', align: 'right', fixed: 'right', className: 'row-actions', render: (_, row) => render(row) })
