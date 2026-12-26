// কাস্টমার পোর্টালের PWA তথ্য (public/portal.json)
export default function PortalManifest() {
  return (
    <>
      <link rel="manifest" href={`${import.meta.env.BASE_URL}portal.json`} />
      <link rel="apple-touch-icon" href={`${import.meta.env.BASE_URL}portal-192.png`} />
      <meta name="theme-color" content="#1565C0" />
    </>
  )
}
