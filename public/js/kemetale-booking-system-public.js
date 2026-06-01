(function () {
	"use strict";

	const TYPE_META = {
		cabin_trip: {
			label: "Cabin Trip",
			className: "is-cabin",
			cta: "View Cabin Availability",
		},
		confirmed_charter: {
			label: "Confirmed Charter",
			className: "is-charter",
			cta: "Unavailable",
		},
		open_gap: {
			label: "Open Gap",
			className: "is-gap",
			cta: "Submit Gap Inquiry",
		},
	};

	const DAY_MS = 24 * 60 * 60 * 1000;

	function parseDate(value) {
		const parts = String(value || "").split("-").map(Number);

		if (!parts[0]) {
			return new Date();
		}

		return new Date(parts[0], (parts[1] || 1) - 1, parts[2] || 1);
	}

	function formatDate(date) {
		const year = date.getFullYear();
		const month = String(date.getMonth() + 1).padStart(2, "0");
		const day = String(date.getDate()).padStart(2, "0");

		return `${year}-${month}-${day}`;
	}

	function friendlyDate(value) {
		const date = parseDate(value);

		return date.toLocaleDateString(undefined, {
			month: "short",
			day: "numeric",
			year: "numeric",
		});
	}

	function addDays(date, days) {
		const clone = new Date(date.getTime());
		clone.setDate(clone.getDate() + days);

		return clone;
	}

	function daysBetween(start, end) {
		const a = parseDate(start);
		const b = parseDate(end);

		return Math.round((b.getTime() - a.getTime()) / DAY_MS);
	}

	function normalizePayload(block) {
		try {
			return JSON.parse(block.getAttribute("data-kbs-calendar") || "{}");
		} catch (error) {
			return {
				trips: [],
				routes: [],
				minimumNights: 4,
			};
		}
	}

	function getTodayKey() {
		return formatDate(new Date());
	}

	function isTripFutureActive(trip) {
		return trip && trip.end_date && trip.end_date >= getTodayKey();
	}

	function getMonths(trips) {
		const months = [];
		const seen = new Set();

		trips.filter(isTripFutureActive).forEach((trip) => {
			if (!trip.start_date || !trip.end_date) {
				return;
			}

			let cursor = new Date(
				parseDate(trip.start_date).getFullYear(),
				parseDate(trip.start_date).getMonth(),
				1,
			);

			const end = new Date(
				parseDate(trip.end_date).getFullYear(),
				parseDate(trip.end_date).getMonth(),
				1,
			);

			while (cursor <= end) {
				const key = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, "0")}`;

				if (!seen.has(key)) {
					seen.add(key);
					months.push(new Date(cursor.getFullYear(), cursor.getMonth(), 1));
				}

				cursor = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 1);
			}
		});

		months.sort((a, b) => a.getTime() - b.getTime());

		return months.length
			? months
			: [new Date(new Date().getFullYear(), new Date().getMonth(), 1)];
	}

	function tripsForDate(trips, dayKey, filter) {
		return trips.filter((trip) => {
			const inRange = dayKey >= trip.start_date && dayKey <= trip.end_date;
			const matches = filter === "all" || trip.trip_type === filter;
			const futureOrToday = dayKey >= getTodayKey() && isTripFutureActive(trip);

			return inRange && matches && futureOrToday;
		});
	}

	function setFormVisibility(form, isVisible) {
		if (!form) {
			return;
		}

		form.hidden = !isVisible;
		form.style.display = isVisible ? "" : "none";
		form.querySelectorAll("input, select, textarea, button").forEach((field) => {
			field.disabled = !isVisible;
		});
	}


	function getMinimumNightsForTrip(state, trip) {
		if (!trip) {
			return Number(state.minimumNights || 4);
		}

		return trip.trip_type === "cabin_trip" ? 1 : Number(state.minimumNights || 4);
	}

	function getRemainingNightsFromDate(trip, dayKey) {
		if (!trip || !dayKey || dayKey < trip.start_date || dayKey > trip.end_date) {
			return 0;
		}

		return Math.max(0, daysBetween(dayKey, trip.end_date));
	}

	function canUseDateAsStart(state, trip, dayKey) {
		if (!trip || !dayKey || dayKey < getTodayKey()) {
			return false;
		}

		if (trip.trip_type === "confirmed_charter") {
			return false;
		}

		if (trip.trip_type === "open_gap") {
			return getRemainingNightsFromDate(trip, dayKey) >= getMinimumNightsForTrip(state, trip);
		}

		if (trip.trip_type === "cabin_trip") {
			return dayKey >= trip.start_date && dayKey <= trip.end_date;
		}

		return true;
	}

	function getLastSelectableStartDate(state, trip) {
		if (!trip || trip.trip_type !== "open_gap") {
			return trip && trip.end_date ? trip.end_date : "";
		}

		return formatDate(addDays(parseDate(trip.end_date), -getMinimumNightsForTrip(state, trip)));
	}

	function getRoomsForBoat(state, boatId) {
		return (state.rooms || []).filter((room) => String(room.boat_id) === String(boatId));
	}

	function groupRooms(rooms) {
		return rooms.reduce((groups, room) => {
			const group = room.room_group || "Rooms";

			if (!groups[group]) {
				groups[group] = [];
			}

			groups[group].push(room);
			return groups;
		}, {});
	}

	function getSelectedRooms(form) {
		const selected = [];

		if (!form) {
			return selected;
		}

		form.querySelectorAll("[data-kbs-room-card]").forEach((card) => {
			const checkbox = card.querySelector("[data-kbs-room-checkbox]");
			const guests = card.querySelector("[data-kbs-room-guests]");

			if (!checkbox || !guests || !checkbox.checked) {
				return;
			}

			selected.push({
				room_id: Number(checkbox.value || 0),
				room_code: checkbox.getAttribute("data-room-code") || "",
				room_name: checkbox.getAttribute("data-room-name") || "",
				guests: Number(guests.value || 1),
			});
		});

		return selected;
	}

	function syncSelectedRooms(form) {
		const hidden = form ? form.querySelector("[data-kbs-selected-rooms]") : null;

		if (!hidden) {
			return [];
		}

		const selected = getSelectedRooms(form);
		hidden.value = JSON.stringify(selected);

		return selected;
	}

	function getSelectedRoomGuestTotal(form) {
		return getSelectedRooms(form).reduce((total, room) => total + Number(room.guests || 0), 0);
	}

	function updateGuestMode(state) {
		const form = state.block.querySelector("[data-kbs-gap-form]");

		if (!form) {
			return;
		}

		const requestType = form.querySelector("[data-kbs-request-type]");
		const guestsWrap = form.querySelector("[data-kbs-guests-wrap]");
		const guests = form.querySelector("[data-kbs-guests]");
		const calculated = form.querySelector("[data-kbs-room-guest-total]");
		const selectedRooms = syncSelectedRooms(form);
		const selectedTotal = selectedRooms.reduce((total, room) => total + Number(room.guests || 0), 0);
		const isCabin = requestType && requestType.value === "cabin_waitlist";

		if (guestsWrap) {
			guestsWrap.classList.toggle("is-cabin-calculated", !!isCabin);
			guestsWrap.hidden = false;
		}

		if (guests) {
			if (isCabin) {
				guests.value = String(Math.max(0, selectedTotal));
				guests.readOnly = true;
				guests.setAttribute("aria-readonly", "true");
			} else {
				guests.readOnly = false;
				guests.removeAttribute("aria-readonly");
				if (!Number(guests.value || 0)) {
					guests.value = "2";
				}
			}
		}

		if (calculated) {
			calculated.hidden = !isCabin;
			calculated.innerHTML = selectedRooms.length
				? `<div class="kbs-room-total-kicker">Auto-calculated from rooms</div><strong>Total Guests: ${selectedTotal}</strong><span>${selectedRooms.length} preferred room${selectedRooms.length > 1 ? "s" : ""} selected. This total will be saved as the request guest count.</span>`
				: `<div class="kbs-room-total-kicker">Auto-calculated from rooms</div><strong>Total Guests: 0</strong><span>Select one or more rooms below. Total guests will update automatically from room guest dropdowns.</span>`;
		}
	}


	function formatMoney(amount, currency) {
		const value = Number(amount || 0);
		try {
			return new Intl.NumberFormat(undefined, {
				style: "currency",
				currency: currency || "USD",
			}).format(value);
		} catch (error) {
			return `$${value.toFixed(2)}`;
		}
	}

	function getPartnerByCode(state, code) {
		const normalized = String(code || "").trim().toUpperCase();

		if (!normalized) {
			return null;
		}

		return (state.partners || []).find((partner) => {
			return String(partner.partner_code || "").trim().toUpperCase() === normalized;
		}) || null;
	}

	function getBestPricingRule(state, trip, routeId) {
		const boatId = String(trip && trip.boat_id ? trip.boat_id : "0");
		const routeKey = String(routeId || (trip && trip.route_id) || "0");

		return (state.pricingRules || []).find((rule) => {
			const ruleBoat = String(rule.boat_id || "0");
			const ruleRoute = String(rule.route_id || "0");
			const boatMatches = ruleBoat === "0" || ruleBoat === boatId;
			const routeMatches = ruleRoute === "0" || ruleRoute === routeKey;

			return boatMatches && routeMatches;
		}) || null;
	}

	function calculateEstimate(state) {
		const form = state.block.querySelector("[data-kbs-gap-form]");

		if (!form || !state.selectedTrip || !["open_gap", "cabin_trip"].includes(state.selectedTrip.trip_type) || form.hidden) {
			return {
				subtotal: 0,
				discount: 0,
				total: 0,
				currency: "USD",
				partner: null,
				rule: null,
			};
		}

		const durationField = form.querySelector("[data-kbs-duration]");
		const routeField = form.querySelector("[data-kbs-route]");
		const requestType = form.querySelector("[data-kbs-request-type]");
		const partnerCode = form.querySelector("[data-kbs-partner-code]");
		const guests = form.querySelector("[data-kbs-guests]");
		const selectedRooms = syncSelectedRooms(form);
		const nights = Number(durationField && durationField.value ? durationField.value : 0);
		const selectedRoomGuestTotal = selectedRooms.reduce((total, room) => total + Number(room.guests || 0), 0);
		const guestCount = requestType && requestType.value === "cabin_waitlist" ? selectedRoomGuestTotal : Number(guests && guests.value ? guests.value : 1);
		const rule = getBestPricingRule(state, state.selectedTrip, routeField ? routeField.value : 0);
		const currency = rule && rule.currency ? rule.currency : "USD";
		const isCabin = requestType && requestType.value === "cabin_waitlist";
		let subtotal = 0;

		if (!nights) {
			return {
				subtotal: 0,
				discount: 0,
				total: 0,
				currency,
				partner: null,
				rule,
			};
		}

		if (rule) {
			subtotal = Number(rule.base_price || 0) + (Number(rule.per_night_price || 0) * nights);
		} else {
			subtotal = isCabin ? 450 * nights : 4200 + (1250 * nights);
		}

		if (isCabin) {
			const roomCount = selectedRooms.length;
			if (!roomCount || !selectedRoomGuestTotal) {
				subtotal = 0;
			} else if (rule) {
				subtotal = (Number(rule.base_price || 0) * roomCount) + (Number(rule.per_night_price || 0) * nights * roomCount);
			} else {
				subtotal = 450 * nights * roomCount;
			}
		} else if (!rule) {
			subtotal = 4200 + (1250 * nights);
		}

		const partner = getPartnerByCode(state, partnerCode ? partnerCode.value : "");
		let discount = 0;

		if (partner && partner.discount_type === "percentage" && Number(partner.discount_value || 0) > 0) {
			discount = subtotal * (Number(partner.discount_value) / 100);
		} else if (partner && partner.discount_type === "fixed" && Number(partner.discount_value || 0) > 0) {
			discount = Math.min(subtotal, Number(partner.discount_value));
		}

		return {
			subtotal: Math.round(subtotal * 100) / 100,
			discount: Math.round(discount * 100) / 100,
			total: Math.max(0, Math.round((subtotal - discount) * 100) / 100),
			currency,
			partner,
			rule,
			guestCount,
		};
	}

	function updateEstimateBox(state) {
		const form = state.block.querySelector("[data-kbs-gap-form]");
		const box = state.block.querySelector("[data-kbs-price-estimate]");

		if (!form || !box || !state.selectedTrip || !["open_gap", "cabin_trip"].includes(state.selectedTrip.trip_type) || form.hidden) {
			if (box) {
				box.hidden = true;
			}
			return;
		}

		const estimate = calculateEstimate(state);
		const subtotalField = form.querySelector("[data-kbs-estimated-subtotal]");
		const discountField = form.querySelector("[data-kbs-estimated-discount]");
		const totalField = form.querySelector("[data-kbs-estimated-total]");

		if (subtotalField) {
			subtotalField.value = estimate.subtotal;
		}
		if (discountField) {
			discountField.value = estimate.discount;
		}
		if (totalField) {
			totalField.value = estimate.total;
		}

		box.hidden = false;

		const durationField = form.querySelector("[data-kbs-duration]");
		if (!durationField || !durationField.value) {
			box.innerHTML = `
				<div class="kbs-price-estimate-head">
					<span>Estimated Price</span>
					<strong>Not available</strong>
				</div>
				<p>Please select an earlier start date. Minimum ${state.minimumNights || 4} nights are required for this gap.</p>
			`;
			return;
		}

		const requestType = form.querySelector("[data-kbs-request-type]");
		const selectedRooms = getSelectedRooms(form);
		if (requestType && requestType.value === "cabin_waitlist" && !selectedRooms.length) {
			box.innerHTML = `
				<div class="kbs-price-estimate-head">
					<span>Estimated Price</span>
					<strong>Select room(s)</strong>
				</div>
				<p>Select at least one room and guest count to calculate the cabin/waitlist estimate.</p>
			`;
			return;
		}

		box.innerHTML = `
			<div class="kbs-price-estimate-head">
				<span>Estimated Price</span>
				<strong>${formatMoney(estimate.total, estimate.currency)}</strong>
			</div>
			<div class="kbs-price-estimate-grid">
				<div><span>Subtotal</span><strong>${formatMoney(estimate.subtotal, estimate.currency)}</strong></div>
				<div><span>Partner Discount</span><strong>${estimate.discount > 0 ? "-" + formatMoney(estimate.discount, estimate.currency) : "Not applied"}</strong></div>
				<div><span>Pricing Rule</span><strong>${estimate.rule ? estimate.rule.rule_name : "Demo fallback"}</strong></div>
				<div><span>Partner</span><strong>${estimate.partner ? estimate.partner.partner_name : "Direct / no code"}</strong></div>
			</div>
			<p>This is a demo estimate. The final approved price can be adjusted by admin before sending a private booking link.</p>
		`;
	}

	function renderRoomSelection(state, trip) {
		const form = state.block.querySelector("[data-kbs-gap-form]");
		const wrapper = state.block.querySelector("[data-kbs-room-selection]");
		const groupsWrap = state.block.querySelector("[data-kbs-room-groups]");
		const empty = state.block.querySelector("[data-kbs-room-empty]");

		if (!form || !wrapper || !groupsWrap || !trip) {
			return;
		}

		const rooms = getRoomsForBoat(state, trip.boat_id);
		const grouped = groupRooms(rooms);

		groupsWrap.innerHTML = "";

		if (!rooms.length) {
			wrapper.hidden = false;
			if (empty) {
				empty.hidden = false;
			}
			syncSelectedRooms(form);
			return;
		}

		if (empty) {
			empty.hidden = true;
		}

		Object.keys(grouped).forEach((groupName) => {
			const group = document.createElement("div");
			group.className = "kbs-room-group";
			group.innerHTML = `<h4>${groupName}</h4>`;

			const grid = document.createElement("div");
			grid.className = "kbs-room-grid";

			grouped[groupName].forEach((room) => {
				const card = document.createElement("label");
				const max = Math.max(1, Number(room.max_occupancy || 1));
				const options = Array.from({ length: max }, (_, index) => {
					const guests = index + 1;
					return `<option value="${guests}">${guests} guest${guests > 1 ? "s" : ""}</option>`;
				}).join("");

				card.className = "kbs-room-card";
				card.dataset.kbsRoomCard = "1";
				card.innerHTML = `
					<input type="checkbox" value="${room.id}" data-kbs-room-checkbox data-room-code="${room.room_code || ""}" data-room-name="${room.room_name || ""}" />
					<span class="kbs-room-card-main">
						<strong>${room.room_code || "Room"}</strong>
						<small>${room.room_name || groupName}</small>
						<em>Capacity: up to ${max} guest${max > 1 ? "s" : ""}</em>
					</span>
					<select data-kbs-room-guests disabled>${options}</select>
				`;

				grid.appendChild(card);
			});

			group.appendChild(grid);
			groupsWrap.appendChild(group);
		});

		wrapper.hidden = true;
		syncSelectedRooms(form);
	}

	function updateRoomSelectionVisibility(state) {
		const form = state.block.querySelector("[data-kbs-gap-form]");
		const wrapper = state.block.querySelector("[data-kbs-room-selection]");
		const requestType = form ? form.querySelector("[data-kbs-request-type]") : null;

		if (!form || !wrapper || !requestType) {
			return;
		}

		const isCabin = requestType.value === "cabin_waitlist";
		wrapper.hidden = !isCabin;

		form.querySelectorAll("[data-kbs-room-card]").forEach((card) => {
			const checkbox = card.querySelector("[data-kbs-room-checkbox]");
			const guests = card.querySelector("[data-kbs-room-guests]");

			if (!checkbox || !guests) {
				return;
			}

			checkbox.disabled = !isCabin;
			guests.disabled = !isCabin || !checkbox.checked;

			if (!isCabin) {
				checkbox.checked = false;
				card.classList.remove("is-selected");
			}
		});

		syncSelectedRooms(form);
		updateGuestMode(state);
	}

	function resetDetailsPanel(state) {
		state.selectedTrip = null;
		state.selectedDate = "";

		const title = state.block.querySelector("[data-kbs-detail-title]");
		const copy = state.block.querySelector("[data-kbs-detail-copy]");
		const metaWrap = state.block.querySelector("[data-kbs-detail-meta]");
		const form = state.block.querySelector("[data-kbs-gap-form]");
		const messageBox = state.block.querySelector("[data-kbs-form-message]");

		if (title) {
			title.textContent = "Select an Open Gap";
		}

		if (copy) {
			copy.textContent =
				"Click a green Open Gap on the calendar to choose dates and submit a pending inquiry.";
		}

		if (metaWrap) {
			metaWrap.innerHTML = `
				<div>
					<span>Status</span>
					<strong>No availability selected</strong>
				</div>
				<div>
					<span>Next Step</span>
					<strong>Select a green Open Gap</strong>
				</div>
			`;
		}

		if (form) {
			form.reset();
			setFormVisibility(form, false);
			syncSelectedRooms(form);
			updateGuestMode(state);
		}

		const roomSelection = state.block.querySelector("[data-kbs-room-selection]");
		if (roomSelection) {
			roomSelection.hidden = true;
		}

		if (messageBox) {
			messageBox.className = "kbs-form-message";
			messageBox.textContent = "";
		}

		state.block.querySelectorAll(".kbs-day-cell.is-selected").forEach((cell) => {
			cell.classList.remove("is-selected");
		});
	}

	function renderCalendar(state) {
		const monthDate = state.months[state.monthIndex];
		const grid = state.block.querySelector("[data-kbs-calendar-grid]");
		const title = state.block.querySelector("[data-kbs-month-title]");

		if (!monthDate || !grid || !title) {
			return;
		}

		const todayKey = getTodayKey();
		const first = new Date(monthDate.getFullYear(), monthDate.getMonth(), 1);
		const last = new Date(monthDate.getFullYear(), monthDate.getMonth() + 1, 0);
		const offset = (first.getDay() + 6) % 7;
		const gridStart = addDays(first, -offset);
		const total = Math.ceil((offset + last.getDate()) / 7) * 7;

		title.textContent = monthDate.toLocaleDateString(undefined, {
			month: "long",
			year: "numeric",
		});

		grid.innerHTML = "";

		for (let i = 0; i < total; i++) {
			const date = addDays(gridStart, i);
			const dayKey = formatDate(date);
			const isPast = dayKey < todayKey;
			const items = isPast ? [] : tripsForDate(state.trips, dayKey, state.filter);
			const selectableItems = items.filter((trip) => canUseDateAsStart(state, trip, dayKey));
			const hasOnlyUnavailableStart = items.length > 0 && !selectableItems.length;
			const day = document.createElement("button");

			day.type = "button";
			day.className = "kbs-day-cell";
			day.dataset.date = dayKey;

			if (date.getMonth() !== monthDate.getMonth()) {
				day.classList.add("is-outside");
			}

			if (dayKey === todayKey) {
				day.classList.add("is-today");
			}

			if (isPast) {
				day.classList.add("is-past");
				day.disabled = true;
			}

			if (hasOnlyUnavailableStart) {
				day.classList.add("is-unavailable-start");
			}

			day.innerHTML = `<span class="kbs-day-number">${date.getDate()}</span>`;

			if (!items.length) {
				const empty = document.createElement("span");
				empty.className = "kbs-day-empty";
				empty.textContent = isPast ? "Past" : "No event";
				day.appendChild(empty);
			} else {
				items.slice(0, 2).forEach((trip) => {
					const meta = TYPE_META[trip.trip_type] || TYPE_META.open_gap;
					const badge = document.createElement("span");
					const canStartHere = canUseDateAsStart(state, trip, dayKey);

					badge.className = `kbs-day-badge ${meta.className}${canStartHere ? "" : " is-disabled-start"}`;
					badge.textContent = trip.trip_type_label || meta.label;
					badge.dataset.tripId = trip.id;
					if (!canStartHere && trip.trip_type === "open_gap") {
						badge.title = `Not enough nights available. Minimum ${getMinimumNightsForTrip(state, trip)} nights required.`;
					}

					day.appendChild(badge);
				});

				if (selectableItems.length) {
					day.addEventListener("click", () => {
						state.block.querySelectorAll(".kbs-day-cell.is-selected").forEach((cell) => {
							cell.classList.remove("is-selected");
						});

						day.classList.add("is-selected");
						selectTrip(state, selectableItems[0], dayKey);
					});
				} else {
					day.disabled = true;
				}
			}

			grid.appendChild(day);
		}
	}

	function selectTrip(state, trip, clickedDate) {
		if (!trip) {
			resetDetailsPanel(state);
			return;
		}

		state.selectedTrip = trip;
		state.selectedDate = clickedDate || trip.start_date;

		const title = state.block.querySelector("[data-kbs-detail-title]");
		const copy = state.block.querySelector("[data-kbs-detail-copy]");
		const metaWrap = state.block.querySelector("[data-kbs-detail-meta]");
		const form = state.block.querySelector("[data-kbs-gap-form]");
		const tripField = state.block.querySelector("[data-kbs-trip-id]");
		const startField = state.block.querySelector("[data-kbs-start-date]");
		const messageBox = state.block.querySelector("[data-kbs-form-message]");

		const meta = TYPE_META[trip.trip_type] || TYPE_META.open_gap;

		if (title) {
			title.textContent = trip.trip_type_label || meta.label;
		}

		if (messageBox) {
			messageBox.className = "kbs-form-message";
			messageBox.textContent = "";
		}

		if (trip.trip_type === "open_gap" || trip.trip_type === "cabin_trip") {
			const isCabinTrip = trip.trip_type === "cabin_trip";
			const routeField = form ? form.querySelector("[data-kbs-route]") : null;
			const requestType = form ? form.querySelector("[data-kbs-request-type]") : null;
			const submitButton = form ? form.querySelector("[data-kbs-submit-gap]") : null;

			if (copy) {
				copy.textContent = isCabinTrip
					? "This scheduled cabin trip is open for preferred-cabin waitlist requests. Select rooms, guests, and submit your request for admin review."
					: "Choose a start date, duration, route, and request type to submit a pending inquiry.";
			}

			setFormVisibility(form, true);

			if (tripField) {
				tripField.value = trip.id;
			}

			if (startField) {
				const lastSelectableStart = isCabinTrip ? trip.end_date : getLastSelectableStartDate(state, trip);
				startField.min = trip.start_date;
				startField.max = lastSelectableStart || trip.end_date;
				startField.value = isCabinTrip
					? trip.start_date
					: (clickedDate && clickedDate >= trip.start_date && clickedDate <= lastSelectableStart ? clickedDate : trip.start_date);
			}

			if (routeField && trip.route_id) {
				routeField.value = String(trip.route_id);
			}

			if (requestType) {
				Array.from(requestType.options).forEach((option) => {
					option.disabled = isCabinTrip && option.value === "charter";
				});
				requestType.value = isCabinTrip ? "cabin_waitlist" : (requestType.value || "charter");
			}

			if (submitButton) {
				const submitText = submitButton.querySelector("span");
				if (submitText) {
					submitText.textContent = isCabinTrip ? "Submit Cabin Waitlist Request" : "Submit Gap Inquiry";
				}
			}

			renderRoomSelection(state, trip);
			updateRoomSelectionVisibility(state);
			populateDurationOptions(state, trip);
			updateSummary(state);
		} else {
			setFormVisibility(form, false);

			if (copy) {
				copy.textContent = "This date range is already blocked as a confirmed private charter. No inquiry can be submitted for this period.";
			}
		}

		if (metaWrap) {
			metaWrap.innerHTML = `
				<div>
					<span>Selected Date</span>
					<strong>${friendlyDate(state.selectedDate)}</strong>
				</div>
				<div>
					<span>Trip Window</span>
					<strong>${trip.start_label || friendlyDate(trip.start_date)} – ${trip.end_label || friendlyDate(trip.end_date)}</strong>
				</div>
				<div>
					<span>Boat</span>
					<strong>${trip.boat_name || "Kemet"}</strong>
				</div>
				<div>
					<span>Route</span>
					<strong>${trip.route_name || "Route pending"}</strong>
				</div>
				<div>
					<span>Capacity</span>
					<strong>${trip.available_capacity || 0}/${trip.max_capacity || 0}</strong>
				</div>
			`;
		}
	}

	function populateDurationOptions(state, trip) {
		const duration = state.block.querySelector("[data-kbs-duration]");
		const startField = state.block.querySelector("[data-kbs-start-date]");

		if (!duration || !startField || !trip) {
			return;
		}

		const startDate = startField.value || trip.start_date;
		const maxNights = Math.max(0, daysBetween(startDate, trip.end_date));
		const min = trip.trip_type === "cabin_trip" ? 1 : Number(state.minimumNights || 4);

		duration.innerHTML = "";
		duration.disabled = false;

		for (let nights = min; nights <= maxNights; nights++) {
			const option = document.createElement("option");
			option.value = String(nights);
			option.textContent = `${nights} nights`;
			duration.appendChild(option);
		}

		if (trip.trip_type === "cabin_trip" && maxNights > 0) {
			duration.value = String(maxNights);
		}

		if (!duration.options.length) {
			const option = document.createElement("option");
			option.value = "";
			option.textContent = `Minimum ${min} nights not available`;
			duration.appendChild(option);
			duration.disabled = true;
		}
	}

	function updateSummary(state) {
		const form = state.block.querySelector("[data-kbs-gap-form]");

		if (
			!form ||
			!state.selectedTrip ||
			!["open_gap", "cabin_trip"].includes(state.selectedTrip.trip_type) ||
			form.hidden
		) {
			return;
		}

		const startField = form.querySelector("[data-kbs-start-date]");
		const durationField = form.querySelector("[data-kbs-duration]");
		const requestType = form.querySelector("[data-kbs-request-type]");
		const guests = form.querySelector("[data-kbs-guests]");
		const summary = form.querySelector("[data-kbs-form-summary]");
		const submitButton = form.querySelector("[data-kbs-submit-gap]");
		const selectedRooms = syncSelectedRooms(form);
		updateGuestMode(state);
		const selectedRoomGuestTotal = getSelectedRoomGuestTotal(form);

		if (!startField || !durationField || !requestType || !guests || !summary) {
			return;
		}

		const nights = Number(durationField.value || 0);
		const end = nights ? addDays(parseDate(startField.value), nights) : null;
		updateEstimateBox(state);

		if (!nights) {
			summary.innerHTML = `
				<strong>Not enough days available</strong>
				<span>Choose a start date with enough nights remaining in this availability window.</span>
			`;
			if (submitButton) {
				submitButton.disabled = true;
			}
			updateEstimateBox(state);
			return;
		}

		const isCabin = requestType.value === "cabin_waitlist";
		const roomText = isCabin
			? selectedRooms.length
				? `${selectedRooms.length} room${selectedRooms.length > 1 ? "s" : ""} selected`
				: "Select at least one room"
			: "Full boat selected";

		if (submitButton) {
			submitButton.disabled = isCabin && !selectedRooms.length;
		}

		summary.innerHTML = `
			<strong>${friendlyDate(startField.value)} – ${friendlyDate(formatDate(end))}</strong>
			<span>${nights} nights • ${isCabin ? selectedRoomGuestTotal : (guests.value || 1)} guests • ${requestType.options[requestType.selectedIndex].text} • ${roomText}</span>
		`;
	}

	function setMessage(form, message, type) {
		const messageBox = form ? form.querySelector("[data-kbs-form-message]") : null;

		if (!messageBox) {
			return;
		}

		messageBox.className = `kbs-form-message ${type ? `is-${type}` : ""}`;
		messageBox.textContent = message || "";
	}

	function setLoading(button, isLoading) {
		if (!button) {
			return;
		}

		const text = button.querySelector("span");

		if (isLoading) {
			button.dataset.originalText = button.textContent.trim();
			button.disabled = true;
			button.classList.add("is-loading");

			if (text) {
				text.textContent =
					(window.kbsPublic && window.kbsPublic.messages.submitting) ||
					"Submitting...";
			}
		} else {
			button.disabled = false;
			button.classList.remove("is-loading");

			if (button.dataset.originalText && text) {
				text.textContent = button.dataset.originalText;
			}
		}
	}

	function handleSubmit(state, event) {
		event.preventDefault();

		const form = event.currentTarget;
		const button = form.querySelector("[data-kbs-submit-gap]");
		const selectedTrip = state.selectedTrip;
		const formData = new FormData(form);
		const messages = (window.kbsPublic && window.kbsPublic.messages) || {};

		setMessage(form, "", "");

		if (!selectedTrip || !["open_gap", "cabin_trip"].includes(selectedTrip.trip_type)) {
			setMessage(
				form,
				messages.chooseOpenGap || "Please choose an Open Gap or Cabin Trip.",
				"error",
			);
			return;
		}

		const requestType = form.querySelector("[data-kbs-request-type]");
		const selectedRooms = syncSelectedRooms(form);
		const selectedRoomGuestTotal = getSelectedRoomGuestTotal(form);

		if (selectedTrip.trip_type === "cabin_trip" && requestType && requestType.value !== "cabin_waitlist") {
			setMessage(form, "Cabin Trip requests must be submitted as a cabin/waitlist request.", "error");
			return;
		}

		if (requestType && requestType.value === "cabin_waitlist" && !selectedRooms.length) {
			setMessage(form, "Please select at least one room for a cabin/waitlist request.", "error");
			return;
		}

		if (requestType && requestType.value === "cabin_waitlist" && selectedRoomGuestTotal <= 0) {
			setMessage(form, "Selected room guest total must be greater than zero.", "error");
			return;
		}

		if (requestType && requestType.value === "cabin_waitlist") {
			const guests = form.querySelector("[data-kbs-guests]");
			if (guests) {
				guests.value = String(selectedRoomGuestTotal);
			}
		}

		if (!form.checkValidity()) {
			form.reportValidity();
			setMessage(
				form,
				messages.required || "Please complete all required fields.",
				"error",
			);
			return;
		}

		formData.append("action", "kbs_submit_gap_request");
		formData.append("nonce", window.kbsPublic ? window.kbsPublic.nonce : "");

		setLoading(button, true);

		fetch(window.kbsPublic.ajaxUrl, {
			method: "POST",
			credentials: "same-origin",
			body: formData,
		})
			.then((response) => response.json())
			.then((payload) => {
				if (!payload || !payload.success) {
					throw new Error(
						payload && payload.data && payload.data.message
							? payload.data.message
							: messages.error || "Submission failed.",
					);
				}

				const successMessage =
					payload.data && payload.data.message ?
						payload.data.message
					:	messages.success || "Your inquiry has been submitted successfully.";

				form.reset();

				if (selectedTrip) {
					selectTrip(state, selectedTrip);
				}

				setMessage(form, successMessage, "success");

				const submitButton = form.querySelector("[data-kbs-submit-gap]");
				if (submitButton) {
					submitButton.insertAdjacentHTML(
						"afterend",
						'<div class="kbs-submit-success-inline" data-kbs-inline-success>' +
							successMessage +
							"</div>",
					);
				}

				setTimeout(function () {
					const inlineSuccess = form.querySelector("[data-kbs-inline-success]");
					if (inlineSuccess) {
						inlineSuccess.remove();
					}
				}, 8000);
			})
			.catch((error) => {
				setMessage(
					form,
					error.message || messages.error || "Submission failed.",
					"error",
				);
			})
			.finally(() => setLoading(button, false));
	}

	function initBlock(block) {
		const payload = normalizePayload(block);
		const trips = Array.isArray(payload.trips) ? payload.trips.filter(isTripFutureActive) : [];
		const form = block.querySelector("[data-kbs-gap-form]");

		const state = {
			block,
			trips,
			routes: Array.isArray(payload.routes) ? payload.routes : [],
			rooms: Array.isArray(payload.rooms) ? payload.rooms : [],
			pricingRules: Array.isArray(payload.pricingRules) ? payload.pricingRules : [],
			partners: Array.isArray(payload.partners) ? payload.partners : [],
			minimumNights: Number(
				payload.minimumNights ||
					(window.kbsPublic && window.kbsPublic.minimumNights) ||
					4,
			),
			months: getMonths(trips),
			monthIndex: 0,
			filter: "all",
			selectedTrip: null,
			selectedDate: "",
		};

		const firstAvailableMonthIndex = state.months.findIndex((month) => {
			const monthKey = `${month.getFullYear()}-${String(month.getMonth() + 1).padStart(2, "0")}`;

			return trips.some((trip) => trip.end_date.slice(0, 7) === monthKey || trip.start_date.slice(0, 7) === monthKey);
		});

		if (firstAvailableMonthIndex >= 0) {
			state.monthIndex = firstAvailableMonthIndex;
		}

		const prevButton = block.querySelector("[data-kbs-prev-month]");
		const nextButton = block.querySelector("[data-kbs-next-month]");

		if (prevButton) {
			prevButton.addEventListener("click", () => {
				state.monthIndex =
					state.monthIndex <= 0 ? state.months.length - 1 : state.monthIndex - 1;

				renderCalendar(state);
				resetDetailsPanel(state);
			});
		}

		if (nextButton) {
			nextButton.addEventListener("click", () => {
				state.monthIndex =
					state.monthIndex >= state.months.length - 1 ? 0 : state.monthIndex + 1;

				renderCalendar(state);
				resetDetailsPanel(state);
			});
		}

		block.querySelectorAll("[data-kbs-filter]").forEach((button) => {
			button.addEventListener("click", () => {
				block.querySelectorAll("[data-kbs-filter]").forEach((item) => {
					item.classList.remove("is-active");
				});

				button.classList.add("is-active");
				state.filter = button.getAttribute("data-kbs-filter") || "all";

				renderCalendar(state);
				resetDetailsPanel(state);
			});
		});

		if (form) {
			const startField = form.querySelector("[data-kbs-start-date]");

			form.addEventListener("change", (event) => {
				if (event.target && event.target.matches("[data-kbs-request-type]")) {
					updateRoomSelectionVisibility(state);
					updateGuestMode(state);
					updateSummary(state);
				}

				if (event.target && event.target.matches("[data-kbs-room-checkbox]")) {
					const card = event.target.closest("[data-kbs-room-card]");
					const guests = card ? card.querySelector("[data-kbs-room-guests]") : null;
					if (card) {
						card.classList.toggle("is-selected", event.target.checked);
					}
					if (guests) {
						guests.disabled = !event.target.checked;
						if (!event.target.checked) {
							guests.value = "1";
						}
					}
					syncSelectedRooms(form);
					updateGuestMode(state);
					updateSummary(state);
				}

				if (event.target && event.target.matches("[data-kbs-room-guests]")) {
					const card = event.target.closest("[data-kbs-room-card]");
					const checkbox = card ? card.querySelector("[data-kbs-room-checkbox]") : null;
					if (checkbox && !checkbox.checked) {
						checkbox.checked = true;
						event.target.disabled = false;
						if (card) {
							card.classList.add("is-selected");
						}
					}
					syncSelectedRooms(form);
					updateGuestMode(state);
					updateSummary(state);
				}
			});

			["change", "input"].forEach((eventName) => {
				form.addEventListener(eventName, () => {
					if (state.selectedTrip) {
						if (eventName === "change" && document.activeElement === startField) {
							populateDurationOptions(state, state.selectedTrip);
						}

						updateSummary(state);
					}
				});
			});

			form.addEventListener("submit", (event) => handleSubmit(state, event));
		}

		renderCalendar(state);
		resetDetailsPanel(state);
	}

	document.addEventListener("DOMContentLoaded", function () {
		document.querySelectorAll("[data-kbs-booking]").forEach(initBlock);
	});
})();
