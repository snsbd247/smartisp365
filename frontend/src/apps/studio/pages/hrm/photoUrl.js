// ছবি বদলালে ফাইলের নামও বদলায়, তাই ?v= দিয়ে নতুনটা আসে
export const photoUrl = (e) => `/studio/hrm/employees/${e.id}/photo?v=${e.photo}`
