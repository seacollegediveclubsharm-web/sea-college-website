/**
 * Sea College Dive Club — WebMCP Tool Registration (navigator.modelContext)
 * Exposes structured in-browser tools for AI agents (ChatGPT, Claude, Gemini, etc.).
 */
(function () {
  'use strict';

  var CATALOG_SUMMARY = [
    { id: 'house-reef-dsd-1', category: 'trips', name: 'Quick House Reef Discover Scuba Diving (1 Dive)', price_eur: 30, url: 'https://seacollegediveclub.com/diving-trips-sharm-el-sheikh' },
    { id: 'boat-dsd-all-in', category: 'trips', name: 'All-Inclusive 2-Dive Boat Discover Scuba Diving', price_eur: 100, url: 'https://seacollegediveclub.com/diving-trips-sharm-el-sheikh' },
    { id: 'certified-2-dive-day', category: 'trips', name: 'Certified Diver Full-Day Boat (2 Dives)', price_eur: 85, url: 'https://seacollegediveclub.com/diving-trips-sharm-el-sheikh' },
    { id: 'certified-6-dive-pack', category: 'trips', name: 'Certified Diver 6-Dive Pack (3 Days)', price_eur: 210, url: 'https://seacollegediveclub.com/diving-trips-sharm-el-sheikh' },
    { id: 'certified-10-dive-pack', category: 'trips', name: 'Certified Diver 10-Dive Pack (5 Days)', price_eur: 350, url: 'https://seacollegediveclub.com/diving-trips-sharm-el-sheikh' },
    { id: 'padi-open-water', category: 'courses', name: 'PADI Open Water Diver Course', price_eur: 400, url: 'https://seacollegediveclub.com/diving-courses-sharm-el-sheikh' },
    { id: 'padi-advanced-open-water', category: 'courses', name: 'PADI Advanced Open Water Diver Course', price_eur: 320, url: 'https://seacollegediveclub.com/courses/padi-advanced-open-water-diver-sharm-el-sheikh' },
    { id: 'padi-nitrox', category: 'courses', name: 'PADI Enriched Air (Nitrox) Specialty', price_eur: 150, url: 'https://seacollegediveclub.com/courses/padi-enriched-air-nitrox-sharm-el-sheikh' },
    { id: 'mega-bundle', category: 'bundles', name: 'PADI MEGA Bundle (Open Water + Advanced + Nitrox)', price_eur: 600, url: 'https://seacollegediveclub.com/padi-course-bundles-sharm-el-sheikh' },
    { id: 'white-island-ras-mohammed', category: 'snorkeling', name: 'White Island & Ras Mohammed Full-Day Snorkeling Yacht', price_eur: 55, url: 'https://seacollegediveclub.com/snorkeling-and-boats-sharm-el-sheikh' },
    { id: 'private-tiran-speedboat-2h', category: 'snorkeling', name: 'Private Tiran Island Speedboat (2 Hours, per boat)', price_eur: 150, url: 'https://seacollegediveclub.com/tours/tiran-island-private-speedboat-2-hours' },
    { id: 'private-yacht-full-day', category: 'snorkeling', name: 'Full-Day Private Yacht Charter (1–5 Guests)', price_eur: 550, url: 'https://seacollegediveclub.com/snorkeling-and-boats-sharm-el-sheikh' }
  ];

  function registerSeaCollegeTools() {
    if (typeof navigator === 'undefined' || !navigator.modelContext || typeof navigator.modelContext.registerTool !== 'function') {
      return;
    }

    var mc = navigator.modelContext;

    mc.registerTool({
      name: 'search_diving_catalog',
      description: 'Search Sea College Dive Club tours, PADI courses, bundles, snorkeling trips, and private boats in Sharm El Sheikh with transparent EUR pricing.',
      inputSchema: {
        type: 'object',
        properties: {
          query: { type: 'string', description: 'Keyword to search (e.g. tiran, open water, nitrox, private, beginner).' },
          category: { type: 'string', enum: ['all', 'trips', 'courses', 'bundles', 'snorkeling'], description: 'Optional category filter.' }
        }
      },
      execute: async function (args) {
        var q = String((args && args.query) || '').trim().toLowerCase();
        var cat = String((args && args.category) || 'all').trim().toLowerCase();
        var results = CATALOG_SUMMARY.filter(function (item) {
          var catOk = cat === 'all' || cat === '' || item.category === cat;
          var qOk = q === '' || item.name.toLowerCase().indexOf(q) !== -1 || item.id.indexOf(q) !== -1;
          return catOk && qOk;
        });
        return {
          currency: 'EUR',
          deposit_policy: '€0 upfront online booking deposit — pay on arrival',
          count: results.length,
          items: results,
          full_price_list_url: 'https://seacollegediveclub.com/prices',
          llms_full_url: 'https://seacollegediveclub.com/llms-full.txt'
        };
      }
    });

    mc.registerTool({
      name: 'get_business_info',
      description: 'Return verified Sea College Dive Club resort details, PADI 5 Star & CDWS credentials, Al Montazah beachfront location, contact channels, and transparent fee rules.',
      inputSchema: {
        type: 'object',
        properties: {}
      },
      execute: async function () {
        return {
          name: 'Sea College Dive Club',
          credentials: ['Official PADI 5 Star Dive Resort', 'CDWS Accredited', 'PADI Adopt the Blue Conservation Partner'],
          location: 'Al Montazah Beachfront (inside Cyrene Sharm Hotel & Ivy Cyrene Island Aqua Park Resort), Sharm El Sheikh, South Sinai, Egypt',
          opening_hours: 'Daily 08:00–18:00 (Cairo time)',
          languages: ['en', 'ru', 'it', 'de', 'pl', 'fr', 'ar', 'zh'],
          website: 'https://seacollegediveclub.com/',
          contact_email: 'info@seacollegediveclub.com',
          whatsapp_url: 'https://wa.me/201033991525',
          transparent_fees_eur: {
            online_deposit: 0,
            marine_park_fee_per_day: 5,
            optional_full_scuba_gear_per_day: 25,
            optional_12l_nitrox_32_pct_per_tank: 8,
            check_dive_if_over_6_months_inactive: 25,
            scuba_review_if_over_12_months_inactive: 50
          }
        };
      }
    });

    mc.registerTool({
      name: 'calculate_dive_quote',
      description: 'Calculate a transparent EUR total for scuba diving, PADI courses, or snorkeling at Sea College Dive Club including mandatory marine park fees and optional gear/Nitrox.',
      inputSchema: {
        type: 'object',
        properties: {
          base_price_eur: { type: 'number', description: 'Base price per person in EUR.' },
          divers: { type: 'integer', minimum: 1, description: 'Number of divers or guests.' },
          days: { type: 'integer', minimum: 1, description: 'Number of boat/reef days (default 1).' },
          include_gear_rental: { type: 'boolean', description: 'Include €25/person/day full scuba equipment rental.' },
          include_nitrox: { type: 'boolean', description: 'Include €16/person/day (2 x €8) 32% Nitrox.' }
        },
        required: ['base_price_eur', 'divers']
      },
      execute: async function (args) {
        var base = Number((args && args.base_price_eur) || 0);
        var divers = Math.max(1, parseInt((args && args.divers) || 1, 10));
        var days = Math.max(1, parseInt((args && args.days) || 1, 10));
        var gear = Boolean(args && args.include_gear_rental) ? (25 * divers * days) : 0;
        var nitrox = Boolean(args && args.include_nitrox) ? (16 * divers * days) : 0;
        var park = 5 * divers * days;
        var subtotal = base * divers;
        var total = subtotal + park + gear + nitrox;
        return {
          currency: 'EUR',
          divers: divers,
          days: days,
          breakdown_eur: {
            base_subtotal: subtotal,
            mandatory_marine_park_fee: park,
            optional_scuba_gear: gear,
            optional_nitrox_32: nitrox,
            total_payable_on_arrival: total,
            upfront_online_deposit: 0
          },
          calculator_url: 'https://seacollegediveclub.com/prices#dive-calculator'
        };
      }
    });

    mc.registerTool({
      name: 'request_booking_inquiry',
      description: 'Pre-fill the on-page Sea College Dive Club booking inquiry form or generate a direct WhatsApp concierge booking link with €0 upfront deposit.',
      inputSchema: {
        type: 'object',
        properties: {
          name: { type: 'string', description: 'Guest full name.' },
          email: { type: 'string', description: 'Guest email address.' },
          activity: { type: 'string', description: 'Desired dive trip, PADI course, or private boat.' },
          date: { type: 'string', description: 'Preferred date (YYYY-MM-DD).' },
          guests: { type: 'integer', minimum: 1, description: 'Number of guests.' }
        },
        required: ['activity']
      },
      execute: async function (args) {
        var name = String((args && args.name) || '').trim();
        var email = String((args && args.email) || '').trim();
        var activity = String((args && args.activity) || '').trim();
        var date = String((args && args.date) || '').trim();
        var guests = Math.max(1, parseInt((args && args.guests) || 1, 10));

        var form = document.querySelector('form[toolname="submit_dive_booking_inquiry"], form[data-lead-form]');
        var prefilled = false;
        if (form) {
          var setVal = function (sel, val) {
            if (!val) return;
            var el = form.querySelector(sel);
            if (el) {
              el.value = val;
              el.dispatchEvent(new Event('input', { bubbles: true }));
              el.dispatchEvent(new Event('change', { bubbles: true }));
            }
          };
          setVal('input[name="name"]', name);
          setVal('input[name="email"]', email);
          setVal('input[name="date"]', date);
          setVal('input[name="guests"]', String(guests));
          setVal('textarea[name="message"]', 'Interested in: ' + activity + (date ? ' on ' + date : '') + ' (' + guests + ' guest(s)).');
          prefilled = true;
        }

        var waText = 'Hello Sea College Dive Club! I would like to book: ' + activity +
          (date ? ' on ' + date : '') + ' for ' + guests + ' guest(s).' +
          (name ? ' Name: ' + name + '.' : '');

        return {
          status: prefilled ? 'form_prefilled' : 'whatsapp_link_ready',
          deposit_eur: 0,
          booking_page_url: 'https://seacollegediveclub.com/contact',
          whatsapp_url: 'https://wa.me/201033991525?text=' + encodeURIComponent(waText)
        };
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', registerSeaCollegeTools);
  } else {
    registerSeaCollegeTools();
  }
})();
