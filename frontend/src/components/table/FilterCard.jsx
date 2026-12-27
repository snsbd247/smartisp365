import { cloneElement, Fragment, isValidElement, useRef, useState } from 'react'
import { Button, DatePicker, Input, Popover, Select, Space } from 'antd'
import { DeleteOutlined, DownOutlined, FilterOutlined, PlusOutlined, ReloadOutlined, SearchOutlined, UpOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useStored } from '@/hooks/useStored'
import { activeFilters } from './columns'

const stamp = (filters) => JSON.stringify(Object.entries(activeFilters(filters)).sort(([a], [b]) => a.localeCompare(b)))
const isSearch = (el) => el.type === Input.Search && el.props.onSearch && !el.props.onChange

/**
 * তালিকার উপরের ফিল্টারের কার্ড। fields = পেজের নিজের ঘরগুলো (splitToolbar); placeholder (বা aria-label) থেকে ঘরের নাম উপরে বসে।
 * লেখার ঘর (Input.Search) "খুঁজুন" বা Enter এ কাজ করে, বাকিগুলো বাছলেই। view = useFilters এর তৃতীয় মান; id = সেভ করা ফিল্টার মনে রাখার নাম।
 */
export default function FilterCard({ id, view, hint, fields }) {
  const { t } = useTranslation()
  const body = useRef(null)
  const [saved, setSaved] = useStored(`views:${id}`, [])
  const [version, setVersion] = useState(0) // ফিল্টার এখান থেকে বদলালে লেখার ঘর নতুন করে বসে
  const [open, setOpen] = useState(() => window.innerWidth >= 768) // মোবাইলে গুটানো থাকে
  const [naming, setNaming] = useState(false)
  const [name, setName] = useState('')

  const now = stamp(view.filters)
  const changed = now !== stamp(view.initial)
  const current = changed ? saved.find((v) => stamp(v.filters) === now)?.name : ''
  const count = JSON.parse(now).length

  const apply = (filters) => {
    view.apply(filters)
    setVersion((v) => v + 1)
  }

  function save() {
    const label = name.trim()
    if (!label) return
    setSaved((list) => [...list.filter((v) => v.name !== label), { name: label, filters: activeFilters(view.filters) }].slice(-20))
    setName('')
    setNaming(false)
  }

  const searches = fields.filter(isSearch)
  const search = () => body.current.querySelectorAll('input[data-search]').forEach((input, i) => searches[i].props.onSearch(input.value))

  const field = (el) => {
    if (!isValidElement(el)) return el
    const { placeholder, defaultValue, onSearch, maxLength, ...props } = el.props
    const label = (typeof placeholder === 'string' && placeholder) || props['aria-label'] || (el.type === DatePicker.RangePicker && t('list.dates'))
    if (isSearch(el)) {
      return (
        <label key={el.key} className="filter-field wide">
          <span>{t('list.find')}</span>
          <Input data-search allowClear prefix={<SearchOutlined />} placeholder={placeholder} defaultValue={defaultValue} maxLength={maxLength} onPressEnter={search} onClear={() => onSearch('')} />
        </label>
      )
    }
    if (!label) return <div key={el.key} className="filter-check">{el}</div>
    return (
      <div key={el.key} className={el.type === DatePicker.RangePicker ? 'filter-field wide' : 'filter-field'}>
        <span>{label}</span>
        {cloneElement(el, { 'aria-label': label, ...(el.type === Select && placeholder && { placeholder: t('list.all') }) })}
      </div>
    )
  }

  return (
    <section className={open ? 'panel-card filter-card' : 'panel-card filter-card shut'}>
      <div className="filter-head">
        <button type="button" className="filter-title" aria-expanded={open} onClick={() => setOpen(!open)}>
          <FilterOutlined /> {t('list.filter')}
          {hint && open && <small>({hint})</small>}
          {!open && count > 0 && <i>{count}</i>}
          {open ? <UpOutlined style={{ fontSize: 10 }} /> : <DownOutlined style={{ fontSize: 10 }} />}
        </button>
        {open && (
          <>
            <div className="filter-saved">
              {t('list.views')}
              <Select
                value={current}
                placeholder={t('list.viewOwn')}
                aria-label={t('list.views')}
                style={{ width: 175 }}
                popupMatchSelectWidth={230}
                options={[{ value: '', label: t('list.viewDefault') }, ...saved.map((v) => ({ value: v.name, label: v.name }))]}
                onChange={(v) => apply(v ? saved.find((x) => x.name === v).filters : view.initial)}
                optionRender={({ value, label }) => (
                  <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                    {label}
                    {value && (
                      <Button
                        size="small"
                        type="text"
                        danger
                        icon={<DeleteOutlined />}
                        aria-label={`${t('common.delete')} ${value}`}
                        onClick={(e) => {
                          e.stopPropagation()
                          setSaved((list) => list.filter((x) => x.name !== value))
                        }}
                      />
                    )}
                  </div>
                )}
              />
            </div>
            <Popover
              trigger="click"
              placement="bottomRight"
              open={naming}
              onOpenChange={setNaming}
              content={
                changed ? (
                  <Space.Compact style={{ width: 260 }}>
                    <Input autoFocus value={name} maxLength={40} placeholder={t('list.viewName')} onChange={(e) => setName(e.target.value)} onPressEnter={save} />
                    <Button type="primary" disabled={!name.trim()} onClick={save}>
                      {t('common.save')}
                    </Button>
                  </Space.Compact>
                ) : (
                  <div style={{ width: 240 }}>{t('list.viewsEmpty')}</div>
                )
              }
            >
              <Button color="primary" variant="outlined" icon={<PlusOutlined />}>
                {t('list.saveView')}
              </Button>
            </Popover>
          </>
        )}
      </div>
      {open && (
        <div className="filter-body" ref={body}>
          <Fragment key={version}>{fields.map(field)}</Fragment>
          <div className="filter-go">
            {searches.length > 0 && (
              <Button type="primary" icon={<SearchOutlined />} onClick={search}>
                {t('list.find')}
              </Button>
            )}
            <Button icon={<ReloadOutlined />} onClick={() => apply(view.initial)}>
              {t('list.reset')}
            </Button>
          </div>
        </div>
      )}
    </section>
  )
}
