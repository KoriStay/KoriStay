<template>
  <svg viewBox="0 0 560 200" fill="none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
    <defs>
      <linearGradient id="fade">
        <stop stop-color="white" stop-opacity="0" />
        <stop offset=".26" stop-color="white" />
      </linearGradient>
      <mask id="haze"><rect width="560" height="200" fill="url(#fade)" /></mask>
      <g id="palm">
        <path d="M0 0Q-9 -69 17 -129Q0 -70 8 0Z" fill="#327355" />
        <g transform="translate(16 -126)" fill="#327355">
          <path d="M0 0Q-49 -21 -69 19L-49 6L-52 14L-36 3L-39 9L-25 2Z" />
          <path d="M0 0Q-42 0 -45 48L-36 31L-36 38L-22 18L-24 26L-12 11Z" />
          <path d="M0 0Q-25 -43 -62 -22L-39 -21L-45 -17L-26 -14L-31 -11Z" />
          <path d="M0 0Q34 -42 65 -14L42 -17L48 -13L28 -12L33 -8Z" />
          <path d="M0 0Q51 -13 57 33L43 17L44 24L31 11L33 17L23 8Z" />
          <path d="M0 0Q34 11 23 54L18 37L15 42L12 24L9 30Z" />
          <path d="M0 0Q-8 -41 29 -42L16 -34L22 -34L10 -22L15 -25Z" />
        </g>
      </g>
      <pattern id="slats" width="6" height="10" patternUnits="userSpaceOnUse">
        <rect width="6" height="10" fill="#386951" />
        <path d="M1 0V10" stroke="#89aa85" stroke-width="1.6" />
      </pattern>
    </defs>
    <g mask="url(#haze)">
      <circle cx="212" cy="78" r="49" fill="#ffe3a2" />
      <path d="M0 101L73 82L124 92Q192 47 247 87Q291 98 365 60L560 98V184H0Z" fill="#c8dfc6" />
      <path d="M0 133Q127 86 226 103T560 50V178H0Z" fill="#a8ceb2" />
      <path d="M0 119Q70 111 157 131T315 102L560 87V175H0Z" fill="#78ad90" />
      <path d="M0 146H560V200H0" fill="#a6d5c2" />
      <path
        d="M30 160H194M96 171H222M175 182H271M74 191H186M312 189H428M159 153H217"
        stroke="#e7f6df"
        stroke-width="3"
        stroke-linecap="round"
      />
      <path
        d="M89 54q7 -3 11 3q1 -7 9 -8M116 36q5 -2 9 2q1 -6 8 -7M130 62q5 -3 9 1q0 -4 6 -7"
        stroke="#48836b"
        stroke-width="2"
        stroke-linecap="round"
      />
      <use href="#palm" transform="translate(258 146) scale(.72)" />
      <use href="#palm" transform="translate(424 142) scale(-.86 .86)" />
      <path d="M211 156L314 137H560V187Z" fill="#6f9e7c" />
      <path d="M243 132L513 132L555 165L204 158Z" fill="#f2e6c7" />
      <path d="M204 158L555 165V174L204 162Z" fill="#53896c" />
      <path d="M324 78H492V144H324Z" fill="#ffedcb" />
      <path d="M348 84H486V144H348Z" fill="url(#slats)" />
      <path d="M342 50H446Q462 72 512 93H343Z" fill="#36684f" />
      <path d="M345 62H455M363 72H468M410 82H486" stroke="#56866a" stroke-width="2" />
      <path d="M244 101L327 56L401 100V148H244Z" fill="#fff4d8" />
      <path d="M219 107Q290 80 326 39Q348 70 419 102L401 105L326 65L239 109Z" fill="#184e3c" />
      <path d="M243 100L326 59L402 99M260 99H390V146H260Z" stroke="#966d45" stroke-width="4" />
      <path d="M264 103H386V146H264Z" fill="#315f4c" />
      <path d="M272 105H294V144H272ZM352 105H378V144H352Z" fill="#ffe5ae" />
      <path
        d="M303 104V146M326 104V146M345 104V146M285 104V146M365 104V146"
        stroke="#d3b27a"
        stroke-width="3"
      />
      <path d="M236 149H410M228 155H417" stroke="#b49360" stroke-width="4" />
      <path d="M0 196Q40 134 96 163Q139 114 170 160Q213 135 247 200H0" fill="#568d68" />
      <path d="M290 200Q353 154 408 173Q413 122 462 139Q495 90 560 128V200Z" fill="#4f936c" />
      <use href="#palm" transform="translate(509 182) scale(1.03)" />
      <use href="#palm" transform="translate(483 186) scale(-.68 .68)" />
      <path d="M370 200Q416 155 448 179Q461 141 505 165Q526 124 560 143V200Z" fill="#245d46" />
      <g fill="#99c481">
        <path
          v-for="i in 8"
          :key="i"
          d="M0 0Q-11 -28 -2 -44Q10 -18 0 0"
          :transform="'translate(435 207) rotate(' + (i * 23 - 105) + ')'"
        />
      </g>
    </g>
  </svg>
</template>
