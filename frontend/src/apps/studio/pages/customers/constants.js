export const CONNECTION_TYPES = ['pppoe', 'hotspot', 'dhcp', 'static']
// hotspot = শুধু অনলাইনে WiFi কোড কেনে; মাসিক কাস্টমারের গোনায় আসে না
export const CUSTOMER_STATUSES = ['active', 'suspended', 'pending', 'free', 'left', 'hotspot']
export const KYC_STATUSES = ['pending', 'verified', 'rejected']
export const DOCUMENT_TYPES = ['nid_front', 'nid_back', 'photo', 'agreement', 'other']
export const PAYMENT_METHODS = ['cash', 'bkash', 'nagad', 'bank']
// তালিকার ফিল্টারে: হাতে নেওয়া + অনলাইন গেটওয়ে ও পার্সোনাল ইনবক্সের মাধ্যম (ধাপ ৫)
export const ALL_PAYMENT_METHODS = [...PAYMENT_METHODS, 'sslcommerz', 'rocket', 'upay']
