import { bookingSupport } from '../features/booking/support'

export default defineEventHandler((event) => bookingSupport(event, false))
