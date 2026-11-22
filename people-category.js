(() => {
  const root = document.querySelector("#people-category-grid");
  if (!root || typeof aqiriPeople === "undefined") return;
  const category = document.body.dataset.peopleCategory;
  const filters = {
    // The fellows directory is deliberately limited to profiles
    // that are ready to publish with a portrait and full profile.
    research: (person) => /Research Fellow/.test(person[2]) && Boolean(person[5]),
    administrative: ([slug]) => ["vk-muhammad-qamar-khan", "dr-abdul-basit", "moqadus-habiba", "dr-loqman-ahmad", "dr-amjad-hussain", "dr-memoona-rafi-bajwa"].includes(slug)
  };
  const people = (filters[category] ? aqiriPeople.filter(filters[category]) : []);
  if (category === "administrative") {
    people.sort((a, b) => Number(b[0] === "dr-amjad-hussain") - Number(a[0] === "dr-amjad-hussain"));
  }
  const researchOrder = ["shadeka-jannat", "emiola-habeeb", "dr-ade-jamarudin", "dr-idris-abdur-rahman", "ibraheem-abdulwahab-abdulkareem", "abba-a-dandago"];
  if (category === "research") {
    people.sort((a, b) => researchOrder.indexOf(a[0]) - researchOrder.indexOf(b[0]));
  }
  root.innerHTML = people.length ? people.map(([slug, name, role, title, affiliation, photo]) => `<article class="staff-card" data-person="${slug}">${photo ? `<img class="staff-photo" src="${photo}" alt="${name}">` : ""}${category === "research" || slug === "dr-amjad-hussain" || slug === "vk-muhammad-qamar-khan" ? "" : `<span>${category === "administrative" && slug !== "vk-muhammad-qamar-khan" && slug !== "dr-amjad-hussain" ? "Editorial Associate" : role}</span>`}<h4>${name}</h4><p>${title}${affiliation && slug !== "vk-muhammad-qamar-khan" ? `<br>${affiliation}` : ""}</p><a href="${["dr-amjad-hussain", "vk-muhammad-qamar-khan"].includes(slug) ? `${slug}.html` : `person-profile.html?person=${encodeURIComponent(slug)}`}">View ${category === "research" ? "profile" : "full profile"} <b>→</b></a></article>`).join("") : '<p class="directory-empty">Current appointments will be announced by AQIRI.</p>';
})();
