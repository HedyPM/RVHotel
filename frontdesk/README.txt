Frontdesk — Free Hotel Management System Template by uiCookies
https://uicookies.com/

Frontdesk is a free hotel management system (PMS) template for front-office
staff, built on Bootstrap 5.3.8 and set in a fictional 48-room property, The
Harlow Hotel. It ships a front-office dashboard, reservations with a live-priced
new-booking form, a 14-night tape chart, a room status board, guest profiles,
housekeeping tasks and a sign-in page. The look is charcoal and ivory with a
brass accent, Cormorant Garamond headings and Manrope body text with tabular
figures, in a light and a dark theme. There is no jQuery: every interaction is
plain vanilla JavaScript, and the charts are hand-drawn inline SVG.
Free for personal and commercial use. Attribution is optional but always welcome — https://uicookies.com/license/

WHAT'S INSIDE
  index.html          Dashboard: occupancy, arrivals and departures, ADR, RevPAR,
                      revenue by week, room status, today's arrivals, handover
  reservations.html   Bookings table with filters, sorting, CSV export and the
                      new-booking form with live price calculation
  calendar.html       Tape chart: 48 rooms by 14 nights, booking detail dialog
  rooms.html          Room status board by floor with clean/dirty switch and
                      housekeeper assignment
  guests.html         Guest profiles with preferences, notes and stay history
  housekeeping.html   Tasks by floor with shift, floor and attendant progress
  login.html          Staff sign-in with password reset panel
  css/vendor/         Bootstrap 5.3.8 (minified, self-hosted)
  css/style.css       Design layer: tokens for both themes, then components
  js/vendor/          Bootstrap 5.3.8 bundle (includes Popper)
  js/main.js          Template behaviour, vanilla JavaScript, no jQuery
  img/                Demo photo (CC0, see CREDITS.txt)
  CREDITS.txt         Photo provenance

NOTES
  - Colours, fonts, radii and the dark theme are CSS custom properties at the
    top of css/style.css. The chart and room-status colours were checked for
    colour-blind separation; re-check if you change them.
  - The theme toggle remembers the choice in localStorage and otherwise
    follows the operating system setting.
  - The revenue chart draws from the data table under it on index.html. Edit
    the table and the chart follows.
  - The tape chart reads the JSON block at the bottom of calendar.html (rooms,
    bookings and out-of-order blocks). Replace it with data from your PMS.
  - Forms are front-end only. They validate in the browser and show a success
    state; connect them to your booking system, auth provider or a form
    service to make them live.
  - All names, bookings and figures are fictional. Guest avatars are initials.
