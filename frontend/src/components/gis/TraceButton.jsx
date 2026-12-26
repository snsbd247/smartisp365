import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Button, Drawer } from 'antd'
import { NodeIndexOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import TracePath from './TracePath'

// কাস্টমারের প্রোফাইল → কানেকশন: লাইনের রাস্তা দেখা
export default function TraceButton({ service }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  return (
    <>
      <Button icon={<NodeIndexOutlined />} onClick={() => setOpen(true)}>{t('gis.trace')}</Button>
      {open && (
        <Drawer open size={440} title={t('gis.trace')} onClose={() => setOpen(false)} extra={<Link to={`/studio/gis/map?service=${service.id}`}>{t('gis.showOnMap')}</Link>}>
          <TracePath url={`/studio/gis/trace/${service.id}`} />
        </Drawer>
      )}
    </>
  )
}
