/**
 * IRIA — registration form (Indian + International). Plain JavaScript, no jQuery.
 * Settings come from <script type="application/json" id="regConfig">.
 * Fees shown here are only a preview; the server recalculates everything.
 */
(function () {
    "use strict";

    var cfgNode = document.getElementById("regConfig");
    var form = document.getElementById("reg-form");
    if (!cfgNode || !form) { return; }

    var CFG = JSON.parse(cfgNode.textContent || "{}");
    CFG.old = CFG.old || {};
    var IS_INTL = CFG.formType === "international";
    var IS_USD = CFG.currency === "USD";
    var UI = window.IRIA || { toast: function () {}, openModal: function () {}, closeModal: function () {}, esc: function (v) { return v; }, icons: function () {} };

    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

    var el = {
        country: $("#countryId"), dial: $("#mobile_code"), mobile: $("#mobile"), pincode: $("#pincode"),
        title: $("#title"), fname: $("#fname"), lname: $("#lname"), badge: $("#badgename"),
        institute: $("#institute"), city: $("#cityId"), state: $("#stateId"), email: $("#email"), age: $("#age"),
        verifyBy: $("#verify_by"), memberInput: $("#api_membership_no"), memberBtn: $("#membershipVerify"),
        memberStatus: $("#memberStatus"), memberNo: $("#membership_no"), memberVerified: $("#membership_verified"),
        drawer: $("#member-verify-drawer"), tariffLabel: $("#tariff-mode-label"),
        catEmpty: $("#category-empty"), catEmptyText: $("#category-empty-text"),
        accCount: $("#acc-count"), accInput: $("#total_accompany"),
        coupon: $("#coupon_code"), couponBtn: $("#verifyCoupon"), couponStatus: $("#couponStatus"),
        couponOk: $("#coupon_verified"), couponPrice: $("#coupon_fixed_price"),
        submit: $("#submitBtn"),
        // Past President (Indian form only)
        ppDrawer: $("#pp-verify-drawer"), ppEmail: $("#pp_email"), ppBtn: $("#ppVerify"),
        ppStatus: $("#ppStatus"), ppVerified: $("#pp_verified"), ppCategory: $("#pp_category")
    };

    // =====================================================================
    // Helpers
    // =====================================================================
    function onlyDigits(v) { return String(v || "").replace(/\D+/g, ""); }
    function round2(n) { return Math.round(n * 100) / 100; }
    function fmt(n) {
        if (IS_USD) { var r = round2(n); return "$" + (r % 1 === 0 ? r.toLocaleString("en-US") : r.toFixed(2)); }
        return "₹" + Math.round(n).toLocaleString("en-IN");
    }
    function fmtInr(n) { return "₹" + Math.round(n).toLocaleString("en-IN"); }
    function countryIsIndia() { return el.country.value === "India"; }
    function radioVal(name) { var r = $('input[name="' + name + '"]:checked', form); return r ? r.value : ""; }
    function titleText() { var o = el.title.options[el.title.selectedIndex]; return el.title.value ? o.text : ""; }

    // Same rule as reg_member_type() in PHP
    function memberTypeOf(no) {
        var s = String(no || "").toUpperCase().trim();
        if (/(^|[^A-Z])PLM/.test(s)) { return "PLM"; }
        if (/(^|[^A-Z])EM(?![A-Z])/.test(s)) { return "EM"; }
        return "MEMBER";
    }

    function fieldBox(name) { return $('[data-field="' + name + '"]', form); }
    function setError(name, msg) {
        var box = fieldBox(name);
        if (!box) { return; }
        box.classList.add("has-error");
        var e = $(".field-error", box);
        if (e && msg) { e.textContent = msg; }
    }
    function clearError(name) { var box = fieldBox(name); if (box) { box.classList.remove("has-error"); } }

    form.addEventListener("input", function (e) { var box = e.target.closest("[data-field]"); if (box) { box.classList.remove("has-error"); } });
    form.addEventListener("change", function (e) { var box = e.target.closest("[data-field]"); if (box) { box.classList.remove("has-error"); } });

    function setMemberStatus(type, text) {
        var map = { ok: ["text-emerald-700", "check-circle-2"], err: ["text-rose-600", "x-circle"], wait: ["text-slate-500", "loader-2"], info: ["text-emerald-700", "zap"] };
        var m = map[type] || map.info;
        el.memberStatus.className = "text-xs mt-2 flex items-center gap-1.5 font-medium " + m[0];
        el.memberStatus.innerHTML = '<i data-lucide="' + m[1] + '" class="w-3.5 h-3.5' + (type === "wait" ? " animate-spin" : "") + '"></i><span>' + UI.esc(text) + "</span>";
        UI.icons();
    }

    // =====================================================================
    // Badge preview
    // =====================================================================
    var badgeEdited = el.badge.value.trim() !== "";

    function autoBadgeName() {
        return [titleText(), el.fname.value.trim(), el.lname.value.trim()].filter(Boolean).join(" ");
    }
    function syncBadge() {
        if (!badgeEdited) { el.badge.value = autoBadgeName().slice(0, 40); }
        updatePreview();
    }
    function updatePreview() {
        if (!document.getElementById("preview-name")) { return; }   // badge preview removed from the form
        $("#preview-name").textContent = el.badge.value.trim() || "Dr. Your Name";
        $("#preview-institute").textContent = el.institute.value.trim() || "Institute / Hospital Name";
        var city = el.city.value.trim();
        var country = el.country.value || "";
        $("#preview-city").textContent = city ? city + (country ? ", " + country : "") : (country || "Your City");

        var meal = radioVal("meal") || "Veg.";
        var mealEl = $("#preview-meal");
        var mealMap = {
            "Veg.": ["VEG", "bg-emerald-100 text-emerald-800 border-emerald-200"],
            "Non Veg.": ["NON-VEG", "bg-rose-100 text-rose-800 border-rose-200"],
            "Jain Food": ["JAIN", "bg-amber-100 text-amber-800 border-amber-200"]
        };
        var mm = mealMap[meal] || mealMap["Veg."];
        mealEl.textContent = mm[0];
        mealEl.className = "px-2.5 py-1 rounded-md text-[10px] font-bold border " + mm[1];

        var card = selectedCard();
        var bar = $("#preview-category-bar");
        $("#preview-category").textContent = card ? card.dataset.badge : (IS_INTL ? "INTL DELEGATE" : "DELEGATE");
        var key = card ? card.dataset.key : "";
        var color = "bg-emerald-700";
        if (key === "plm" || key === "resident") { color = "bg-amber-600"; }
        else if (key === "trade" || key === "allied") { color = "bg-indigo-900"; }
        else if (key === "emeritus") { color = "bg-purple-800"; }
        else if (IS_INTL) { color = "bg-indigo-800"; }
        bar.className = color + " text-white py-2 px-3 text-center";
    }

    el.badge.addEventListener("input", function () { badgeEdited = el.badge.value.trim() !== ""; updatePreview(); });
    [el.title, el.fname, el.lname].forEach(function (f) { f.addEventListener("input", syncBadge); f.addEventListener("change", syncBadge); });
    [el.institute, el.city].forEach(function (f) { f.addEventListener("input", updatePreview); });
    $$('input[name="meal"]').forEach(function (r) { r.addEventListener("change", updatePreview); });

    // =====================================================================
    // Country, dial code, mobile, PIN
    // =====================================================================
    function selectDialForCountry(name) {
        var opt = $$("option", el.dial).filter(function (o) { return o.dataset.country === name; })[0];
        if (opt) { el.dial.value = opt.value; opt.selected = true; }
    }
    el.country.addEventListener("change", function () {
        if (el.country.value) { selectDialForCountry(el.country.value); }
        if (countryIsIndia()) { el.pincode.value = onlyDigits(el.pincode.value).slice(0, 6); }
        updatePreview();
    });
    el.mobile.addEventListener("input", function () {
        var d = onlyDigits(this.value);
        var dial = el.dial.value;
        // pasted with country code -> strip it
        if (dial && d.length > 10 && d.indexOf(dial) === 0 && d.length - dial.length >= 6) { d = d.slice(dial.length); }
        this.value = d.slice(0, 14);
    });
    el.pincode.addEventListener("input", function () {
        this.value = countryIsIndia()
            ? onlyDigits(this.value).slice(0, 6)
            : this.value.toUpperCase().replace(/[^A-Z0-9 \-]/g, "").slice(0, 10);
    });

    function mobileValid() {
        var n = onlyDigits(el.mobile.value).replace(/^0+/, "");
        var dial = el.dial.value;
        if (!dial) { return false; }
        if (dial === "91") { return /^[6-9]\d{9}$/.test(n); }
        return n.length >= 6 && n.length <= 14 && (dial.length + n.length) <= 15;
    }

    // =====================================================================
    // Membership
    // =====================================================================
    function isMemberVerified() {
        return radioVal("api_member") === "Yes" && el.memberVerified.value === "1" && el.memberNo.value !== "";
    }
    function resetMembership(keepMessage) {
        el.memberVerified.value = "0";
        el.memberNo.value = "";
        el.memberBtn.disabled = false;
        el.memberBtn.innerHTML = '<i data-lucide="sparkles" class="w-4 h-4"></i><span>Verify &amp; Auto-Fill</span>';
        el.memberBtn.className = "px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:scale-[0.99] text-white font-semibold text-sm rounded-xl shadow-sm transition flex items-center justify-center gap-2 shrink-0";
        if (!keepMessage) { setMemberStatus("info", "Your name and city are filled in automatically after verification."); }
        UI.icons();
    }
    function setVerifyPlaceholder() {
        var by = el.verifyBy.value;
        el.memberInput.placeholder = by === "email" ? "Enter your registered email" : (by === "mobile" ? "Enter your registered mobile" : "e.g., IRIA/1001 or IRIA/PLM/2001");
        el.memberInput.value = "";
    }
    function applyMemberChoice() {
        var choice = radioVal("api_member");
        el.drawer.classList.toggle("hidden", choice !== "Yes");
        if (choice !== "Yes") { el.memberInput.value = ""; }
        if (el.ppDrawer) { el.ppDrawer.classList.toggle("hidden", choice !== "PP"); }
    }

    $$('input[name="api_member"]').forEach(function (r) {
        r.addEventListener("change", function () {
            resetMembership();
            resetPastPresident();
            applyMemberChoice();
            updateCategories(true);
            if (radioVal("api_member") === "Yes") { setTimeout(function () { el.memberInput.focus(); }, 50); }
            if (radioVal("api_member") === "PP" && el.ppEmail) {
                if (!el.ppEmail.value && el.email.value) { el.ppEmail.value = el.email.value.trim(); }
                setTimeout(function () { el.ppEmail.focus(); }, 50);
            }
        });
    });

    // =====================================================================
    // Past President — verified by email (complementary_person_allow table)
    // =====================================================================
    function isPpVerified() {
        return !!el.ppVerified && radioVal("api_member") === "PP" && el.ppVerified.value === "1" && el.ppCategory.value !== "";
    }
    function setPpStatus(type, text) {
        if (!el.ppStatus) { return; }
        var map = { ok: ["text-emerald-700", "check-circle-2"], err: ["text-rose-600", "x-circle"], wait: ["text-slate-500", "loader-2"], info: ["text-amber-800", "info"] };
        var m = map[type] || map.info;
        el.ppStatus.className = "text-xs mt-2 flex items-center gap-1.5 font-medium " + m[0];
        el.ppStatus.innerHTML = '<i data-lucide="' + m[1] + '" class="w-3.5 h-3.5' + (type === "wait" ? " animate-spin" : "") + '"></i><span>' + UI.esc(text) + "</span>";
        UI.icons();
    }
    function lockEmail(email) {
        el.email.value = email;
        el.email.readOnly = true;
        el.email.classList.add("bg-slate-50");
        el.email.title = "Verified email — change it in the Past President box above";
    }
    function unlockEmail() {
        el.email.readOnly = false;
        el.email.classList.remove("bg-slate-50");
        el.email.title = "";
    }
    function markPpVerified(email, name, category) {
        el.ppVerified.value = "1";
        el.ppCategory.value = category;
        el.ppEmail.value = email;
        lockEmail(email);
        setPpStatus("ok", "Verified: " + name + " — registration fee waived.");
        el.ppBtn.innerHTML = '<i data-lucide="check" class="w-4 h-4"></i><span>Verified</span>';
        el.ppBtn.className = "px-5 py-2.5 bg-emerald-100 text-emerald-800 border border-emerald-300 font-semibold text-sm rounded-xl flex items-center justify-center gap-2 shrink-0 cursor-default";
        el.ppBtn.disabled = true;
        UI.icons();
    }
    function resetPastPresident(keepMessage) {
        if (!el.ppVerified) { return; }
        var was = el.ppVerified.value === "1";
        el.ppVerified.value = "0";
        el.ppCategory.value = "";
        el.ppBtn.disabled = false;
        el.ppBtn.innerHTML = '<i data-lucide="shield-check" class="w-4 h-4"></i><span>Verify Email</span>';
        el.ppBtn.className = "px-5 py-2.5 bg-amber-500 hover:bg-amber-600 active:scale-[0.99] text-white font-semibold text-sm rounded-xl shadow-sm transition flex items-center justify-center gap-2 shrink-0";
        if (was) { unlockEmail(); }
        if (!keepMessage) { setPpStatus("info", "Your registration fee is waived. Accompanying persons and workshops are charged as usual."); }
        UI.icons();
    }

    if (el.ppBtn) {
        el.ppEmail.addEventListener("input", function () {
            if (el.ppVerified.value === "1") { resetPastPresident(); updateCategories(); }
        });
        el.ppEmail.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); el.ppBtn.click(); } });
        el.ppBtn.addEventListener("click", function () {
            if (el.ppVerified.value === "1") { return; }
            var email = el.ppEmail.value.trim().toLowerCase();
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { setPpStatus("err", "Please enter a valid email address."); el.ppEmail.focus(); return; }

            el.ppBtn.disabled = true;
            setPpStatus("wait", "Checking…");
            fetch("./api/verify-complimentary.php", {
                method: "POST", credentials: "same-origin",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ email: email })
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (json) { return { ok: res.ok, json: json }; });
            }).then(function (r) {
                var json = r.json || {};
                var p = json.data && json.data.person;
                if (!r.ok || !json.success || !p || !p.category) {
                    resetPastPresident(true);
                    setPpStatus("err", json.message || "This email could not be verified.");
                    return;
                }
                markPpVerified(p.email, p.name, p.category);

                var t = String(p.title || "").replace(/\./g, "").trim().toLowerCase();
                if (t && !el.title.value) {
                    var opt = $$("option", el.title).filter(function (o) { return o.value.toLowerCase() === t; })[0];
                    if (opt) { el.title.value = opt.value; }
                }
                fillIfEmpty(el.fname, p.first_name);
                fillIfEmpty(el.lname, p.last_name);
                fillIfEmpty(el.state, p.state);
                fillIfEmpty(el.city, p.city);
                syncBadge();
                UI.toast("Email verified", "Welcome " + p.name + ". Your complimentary " + (p.category_label || "category") + " registration is unlocked.", "success");
            }).catch(function (e) {
                console.error("Past President verification error:", e);
                resetPastPresident(true);
                setPpStatus("err", "Server error. Please try again.");
            }).then(function () {
                if (el.ppVerified.value !== "1") { el.ppBtn.disabled = false; }
                updateCategories();
            });
        });
    }
    el.verifyBy.addEventListener("change", function () { setVerifyPlaceholder(); resetMembership(); updateCategories(); });
    el.memberInput.addEventListener("input", function () {
        if (el.memberVerified.value === "1") { resetMembership(); updateCategories(); }
    });
    el.memberInput.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); el.memberBtn.click(); } });

    function fillIfEmpty(field, value) { if (field && value && !String(field.value || "").trim()) { field.value = value; } }

    el.memberBtn.addEventListener("click", function () {
        if (el.memberVerified.value === "1") { return; }
        var by = el.verifyBy.value;
        var keyword = el.memberInput.value.trim();
        if (by === "mobile") { keyword = onlyDigits(keyword); }
        if (!keyword) { setMemberStatus("err", "Please enter a value to verify."); el.memberInput.focus(); return; }

        el.memberBtn.disabled = true;
        setMemberStatus("wait", "Checking membership…");

        fetch("./api/verify-membership.php", {
            method: "POST", credentials: "same-origin",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ verify_by: by, keyword: keyword })
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) { return { ok: res.ok, json: json }; });
        }).then(function (r) {
            var json = r.json || {};
            var m = json.data && json.data.member;
            if (!r.ok || !json.success || !json.data || !json.data.verified || !m || !m.membership_no) {
                resetMembership(true);
                setMemberStatus("err", json.message || "Membership not verified.");
                return;
            }
            el.memberNo.value = m.membership_no;
            el.memberVerified.value = "1";
            var name = [m.first_name, m.last_name].filter(Boolean).join(" ");
            setMemberStatus("ok", "Verified: " + name + " (" + m.membership_no + ")");
            el.memberBtn.innerHTML = '<i data-lucide="check" class="w-4 h-4"></i><span>Verified</span>';
            el.memberBtn.className = "px-5 py-2.5 bg-emerald-100 text-emerald-800 border border-emerald-300 font-semibold text-sm rounded-xl flex items-center justify-center gap-2 shrink-0 cursor-default";
            UI.icons();

            fillIfEmpty(el.fname, m.first_name);
            fillIfEmpty(el.lname, m.last_name);
            fillIfEmpty(el.email, m.email);
            fillIfEmpty(el.state, m.state);
            fillIfEmpty(el.city, m.city);
            if (m.mobile) {
                var md = onlyDigits(m.mobile);
                if (md.length > 10 && md.indexOf("91") === 0) { md = md.slice(2); }
                fillIfEmpty(el.mobile, md);
            }
            if (m.country && !el.country.value) {
                var opt = $$("option", el.country).filter(function (o) { return o.value === m.country; })[0];
                if (opt) { el.country.value = m.country; el.country.dispatchEvent(new Event("change")); }
            }
            syncBadge();
            UI.toast("Membership verified", "Welcome " + name + ". Your member category is now unlocked.", "success");
        }).catch(function (e) {
            console.error("Membership verification error:", e);
            resetMembership(true);
            setMemberStatus("err", "Server error. Please try again.");
        }).then(function () {
            if (el.memberVerified.value !== "1") { el.memberBtn.disabled = false; }
            updateCategories();
        });
    });

    // =====================================================================
    // Categories (same rule as reg_allowed_category_keys() in PHP)
    // =====================================================================
    var cards = $$(".cat-card", form);

    function selectedCard() {
        var r = $('input[name="reg_cat"]:checked', form);
        return r ? r.closest(".cat-card") : null;
    }

    function allowedKeys() {
        var choice = radioVal("api_member");
        if (!choice) { return []; }
        if (choice === "PP") { return isPpVerified() ? [el.ppCategory.value] : []; }
        var memberType = isMemberVerified() ? memberTypeOf(el.memberNo.value) : null;
        return cards.filter(function (c) {
            var t = c.dataset.memberType || "";
            if (t === "PP") { return false; }   // Past President only through email verification
            if (IS_INTL) { return true; }
            if (choice === "Yes") { return memberType !== null && t === memberType; }
            return t === "";
        }).map(function (c) { return c.dataset.key; });
    }

    function updateCategories(announce) {
        var allowed = allowedKeys();
        var choice = radioVal("api_member");
        cards.forEach(function (c) {
            var ok = allowed.indexOf(c.dataset.key) !== -1;
            c.classList.toggle("hidden", !ok);
            var input = $("input", c);
            input.disabled = !ok;
            if (!ok && input.checked) { input.checked = false; resetCoupon(true); }
        });
        if (allowed.length === 1) { $("input", cards.filter(function (c) { return c.dataset.key === allowed[0]; })[0]).checked = true; }

        el.catEmpty.classList.toggle("hidden", allowed.length > 0);
        if (!choice) {
            el.catEmptyText.textContent = "Answer “Are you an IRIA Member?” above to see your categories.";
        } else if (choice === "Yes" && !isMemberVerified() && !IS_INTL) {
            el.catEmptyText.textContent = "Verify your membership above to unlock your member category.";
        } else if (choice === "PP" && !isPpVerified()) {
            el.catEmptyText.textContent = "Verify your email above to unlock the complimentary Past President category.";
        }

        if (!choice) {
            el.tariffLabel.textContent = "Choose membership first";
            el.tariffLabel.className = "text-xs font-semibold text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full";
        } else if (IS_INTL) {
            el.tariffLabel.textContent = "Showing International Tariffs (USD)";
            el.tariffLabel.className = "text-xs font-semibold text-indigo-800 bg-indigo-100 px-2.5 py-1 rounded-full";
        } else if (choice === "PP") {
            el.tariffLabel.textContent = isPpVerified() ? "Complimentary Registration" : "Verify email to continue";
            el.tariffLabel.className = "text-xs font-semibold text-amber-800 bg-amber-100 px-2.5 py-1 rounded-full";
        } else if (choice === "Yes") {
            el.tariffLabel.textContent = isMemberVerified() ? "Showing IRIA Member Tariff" : "Verify membership to continue";
            el.tariffLabel.className = "text-xs font-semibold text-emerald-800 bg-emerald-100 px-2.5 py-1 rounded-full";
        } else {
            el.tariffLabel.textContent = "Showing Non-Member Tariffs";
            el.tariffLabel.className = "text-xs font-semibold text-slate-600 bg-slate-100 px-2.5 py-1 rounded-full";
        }

        if (announce && choice) {
            UI.toast("Registration categories updated",
                IS_INTL ? "International tariffs are shown in USD." :
                    (choice === "Yes" ? "Verify your membership to unlock the member tariff." :
                        (choice === "PP" ? "Verify your email to unlock the complimentary category." : "Showing non-member tariffs.")), "info");
        }
        updatePreview();
        updateSummary();
    }

    cards.forEach(function (c) {
        $("input", c).addEventListener("change", function () {
            if (el.couponOk && el.couponOk.value === "1") {
                resetCoupon(true);
                couponMsg("warn", "Category changed — please apply the coupon again.");
            }
            updatePreview();
            updateSummary();
        });
    });

    // =====================================================================
    // Accompanying persons
    // =====================================================================
    function accCount() { return Math.min(Math.max(parseInt(el.accInput.value || "0", 10) || 0, 0), CFG.maxAccompany); }
    function setAccompany(n) {
        n = Math.min(Math.max(n, 0), CFG.maxAccompany);
        el.accInput.value = n;
        el.accCount.textContent = n;
        for (var i = 1; i <= CFG.maxAccompany; i++) {
            var row = $("#accRow_" + i);
            var show = i <= n;
            row.classList.toggle("hidden", !show);
            if (!show) { $$("input", row).forEach(function (f) { f.value = ""; }); clearError("a" + i + "name"); }
        }
        updateSummary();
    }
    $("#acc-minus").addEventListener("click", function () { setAccompany(accCount() - 1); });
    $("#acc-plus").addEventListener("click", function () {
        if (accCount() >= CFG.maxAccompany) {
            UI.toast("Maximum reached", "Up to " + CFG.maxAccompany + " accompanying persons per delegate.", "warning");
            return;
        }
        setAccompany(accCount() + 1);
        var f = $("#a" + accCount() + "name");
        if (f) { f.focus(); }
    });

    // =====================================================================
    // Coupon
    // =====================================================================
    function couponMsg(type, text) {
        if (!el.couponStatus) { return; }
        var cls = { ok: "text-emerald-700 font-semibold", err: "text-rose-600 font-medium", warn: "text-amber-700 font-medium", wait: "text-slate-500" }[type] || "";
        el.couponStatus.className = "text-xs mt-1.5 " + cls;
        el.couponStatus.textContent = text;
    }
    function resetCoupon(keepCode) {
        if (!el.coupon) { return; }
        el.couponOk.value = "0";
        el.couponPrice.value = "0";
        el.coupon.readOnly = false;
        if (!keepCode) { el.coupon.value = ""; }
        couponMsg("", "");
        el.couponBtn.disabled = false;
        el.couponBtn.textContent = "Verify & Apply";
        el.couponBtn.className = "px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold rounded-xl transition shrink-0";
    }
    if (el.coupon) {
        el.coupon.addEventListener("input", function () { this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, ""); });
        el.coupon.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); el.couponBtn.click(); } });
        el.couponBtn.addEventListener("click", function () {
            if (el.couponOk.value === "1") { resetCoupon(false); updateSummary(); return; }
            var card = selectedCard();
            var code = el.coupon.value.trim();
            if (!card) { couponMsg("err", "Please select a registration category first."); return; }
            if (!code) { couponMsg("err", "Please enter a coupon code."); el.coupon.focus(); return; }

            el.couponBtn.disabled = true;
            couponMsg("wait", "Checking coupon…");
            fetch("./api/verify-coupon.php", {
                method: "POST", credentials: "same-origin",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ form_type: CFG.formType, reg_cat: card.dataset.key, coupon_code: code })
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (d) { return { ok: res.ok, d: d }; });
            }).then(function (r) {
                if (!r.ok || !r.d.success) { couponMsg("err", r.d.message || "Invalid coupon code."); return; }
                el.couponOk.value = "1";
                el.couponPrice.value = r.d.fixed_price;
                el.coupon.value = r.d.code || code;
                el.coupon.readOnly = true;
                el.couponBtn.textContent = "Remove";
                el.couponBtn.className = "px-5 py-2.5 bg-white border border-rose-300 text-rose-700 hover:bg-rose-50 text-sm font-semibold rounded-xl transition shrink-0";
                couponMsg("ok", "✓ Coupon applied — registration fee " + fmt(Number(r.d.fixed_price)) + " + GST.");
                UI.toast("Coupon applied", "Code " + el.coupon.value + " applied to your registration fee.", "success");
            }).catch(function () {
                couponMsg("err", "Unable to verify the coupon. Please try again.");
            }).then(function () {
                el.couponBtn.disabled = false;
                updateSummary();
            });
        });
    }

    // =====================================================================
    // Workshops (optional; section exists only when workshop registration is open)
    // =====================================================================
    var wsCards = $$(".ws-card", form);

    function wsClash(a, b) {
        if (a.dataset.date !== b.dataset.date) { return false; }
        return a.dataset.slot === "Full Day" || b.dataset.slot === "Full Day" || a.dataset.slot === b.dataset.slot;
    }
    function selectedWorkshops() {
        return wsCards.filter(function (c) { return $("input", c).checked; });
    }
    function refreshWorkshops() {
        var chosen = selectedWorkshops();
        wsCards.forEach(function (c) {
            var input = $("input", c);
            var tag = $(".ws-clash", c);
            if (input.checked || input.hasAttribute("data-full")) { tag.classList.add("hidden"); return; }
            var clashWith = chosen.filter(function (o) { return o !== c && wsClash(o, c); })[0];
            var full = c.classList.contains("cursor-not-allowed");
            input.disabled = full || !!clashWith;
            c.classList.toggle("opacity-50", full || !!clashWith);
            if (clashWith && !full) {
                tag.textContent = "Same time as " + clashWith.dataset.name;
                tag.classList.remove("hidden");
            } else {
                tag.classList.add("hidden");
            }
        });
        updateSummary();
    }
    wsCards.forEach(function (c) { $("input", c).addEventListener("change", refreshWorkshops); });

    // =====================================================================
    // Fare summary (mirrors reg_calculate() in PHP)
    // =====================================================================
    function calc() {
        var card = selectedCard();
        if (!card) { return null; }
        var list = Number(card.dataset.price) || 0;
        var reg = list;
        var couponOn = el.couponOk && el.couponOk.value === "1";
        if (couponOn) { reg = Number(el.couponPrice.value) || 0; }
        var n = accCount();
        var accEach = Number(CFG.accompanyFee) || 0;
        var g = Number(CFG.gstRate) || 0;
        var ws = selectedWorkshops().map(function (c) { return Number(c.dataset.fee) || 0; });
        var out = { card: card, list: list, reg: reg, discount: list - reg, couponOn: couponOn, n: n, accEach: accEach, wsCount: ws.length };
        if (IS_USD) {
            out.acc = round2(accEach * n);
            out.ws = round2(ws.reduce(function (a, b) { return a + b; }, 0));
            out.sub = round2(reg + out.acc + out.ws);
            out.gst = round2(out.sub * g);
            out.total = round2(out.sub + out.gst);
            var regInr = Math.round(reg * CFG.rate);
            var wsInr = ws.reduce(function (a, b) { return a + Math.round(b * CFG.rate); }, 0);
            var subInr = regInr + Math.round(accEach * CFG.rate) * n + wsInr;
            out.totalInr = subInr + Math.round(subInr * g);
        } else {
            out.acc = Math.round(accEach) * n;
            out.ws = ws.reduce(function (a, b) { return a + Math.round(b); }, 0);
            out.sub = Math.round(reg) + out.acc + out.ws;
            out.gst = Math.round(out.sub * g);
            out.total = out.sub + out.gst;
        }
        return out;
    }

    function summaryHtml(c) {
        if (!c) {
            return '<p class="text-sm text-slate-400 text-center py-4">Select a category to see your fee.</p>';
        }
        var row = function (l, r, cls) { return '<div class="flex justify-between items-start gap-2 text-sm ' + (cls || "text-slate-600") + '"><span>' + l + '</span><span class="font-semibold text-slate-900 whitespace-nowrap">' + r + "</span></div>"; };
        var h = '<div class="space-y-3">';
        h += '<div class="flex justify-between items-start gap-2 text-sm"><div><span class="text-slate-700 font-medium block">Delegate Tariff</span><span class="text-xs text-slate-400">' + UI.esc(c.card.dataset.label) + '</span></div><span class="font-semibold text-slate-900">' + (c.list > 0 ? fmt(c.list) : "Complimentary") + "</span></div>";
        h += row("Accompanying Persons (" + c.n + ")", fmt(c.acc));
        if (wsCards.length) { h += row("Workshops (" + c.wsCount + ")", fmt(c.ws)); }
        if (c.couponOn && c.discount > 0) {
            h += '<div class="flex justify-between items-center text-emerald-700 bg-emerald-50 px-2.5 py-1.5 rounded-lg font-medium text-sm"><span class="text-xs">Coupon (' + UI.esc(el.coupon.value) + ')</span><span class="font-bold">-' + fmt(c.discount) + "</span></div>";
        }
        h += '<div class="flex justify-between items-center text-slate-500 text-xs pt-2 border-t border-slate-100"><span>Applicable GST (' + Math.round(CFG.gstRate * 100) + '%)</span><span class="font-semibold text-slate-700">' + fmt(c.gst) + "</span></div>";
        h += '<div class="pt-3 border-t-2 border-dashed border-slate-200 flex justify-between items-baseline"><div><span class="font-display font-bold text-slate-900 text-base block">Total Payable</span><span class="text-[11px] text-slate-400">Inclusive of all taxes</span></div><span class="font-display text-2xl font-extrabold text-emerald-700">' + fmt(c.total) + "</span></div>";
        if (IS_USD) {
            h += '<p class="text-[11px] text-slate-500 bg-slate-50 rounded-lg px-2.5 py-2">Charged in INR: <strong class="text-slate-800">' + fmtInr(c.totalInr) + "</strong> (@ ₹" + CFG.rate + " per USD)</p>";
        }
        return h + "</div>";
    }

    function updateSummary() {
        var c = calc();
        var html = summaryHtml(c);
        $$(".js-summary").forEach(function (box) { box.innerHTML = html; });
    }

    // =====================================================================
    // Step indicator (scroll spy)
    // =====================================================================
    function setStep(step) {
        for (var i = 1; i <= 3; i++) {
            var active = i <= step;
            var b = $('[data-step-badge="' + i + '"]');
            var t = $('[data-step-title="' + i + '"]');
            b.className = "w-7 h-7 sm:w-8 sm:h-8 rounded-full font-bold text-xs sm:text-sm flex items-center justify-center transition-colors " + (active ? "bg-emerald-700 text-white shadow-sm" : "bg-slate-200 text-slate-600");
            t.className = "text-xs sm:text-sm block leading-tight " + (active ? "font-bold text-emerald-800" : "font-semibold text-slate-600");
        }
        var l1 = $('[data-step-line="1"]'), l2 = $('[data-step-line="2"]');
        l1.style.width = step >= 2 ? "100%" : "50%";
        l2.style.width = step >= 3 ? "100%" : (step === 2 ? "50%" : "0%");
    }
    var sec2 = $("#section-personal"), sec3 = $("#section-registration");
    window.addEventListener("scroll", function () {
        var y = window.scrollY + 220;
        setStep(y >= sec3.offsetTop ? 3 : (y >= sec2.offsetTop ? 2 : 1));
    }, { passive: true });

    // =====================================================================
    // Validation + submit
    // =====================================================================
    function validate() {
        var errors = [];
        var add = function (name, msg) { setError(name, msg); errors.push({ name: name, msg: msg }); };
        $$(".has-error", form).forEach(function (b) { b.classList.remove("has-error"); });

        var choice = radioVal("api_member");
        if (!choice) { add("api_member", "Please choose one option."); }
        else if (choice === "Yes" && !isMemberVerified()) { add("membership", "Please verify your membership, or select the non-member option."); }
        else if (choice === "PP" && !isPpVerified()) { add("pp_email", "Please verify your email, or choose another option."); }

        if (!el.title.value) { add("title", "Select a title."); }
        if (!el.fname.value.trim()) { add("fname", "Enter your first name."); }
        if (!el.badge.value.trim()) { add("badgename", "Enter the name for your badge."); }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(el.email.value.trim())) { add("email", "Enter a valid email address."); }
        if (!mobileValid()) {
            add("mobile", el.dial.value === "91" ? "Enter a valid 10-digit Indian mobile number." : "Enter a valid mobile number (6–14 digits, without country code).");
        }
        if (!radioVal("gender")) { add("gender", "Select gender."); }
        var age = parseInt(el.age.value, 10);
        if (isNaN(age) || age < 18 || age > 99) { add("age", "18 – 99"); }

        if (!el.country.value) { add("country", "Select your country."); }
        else if (IS_INTL && countryIsIndia()) { add("country", "Delegates from India please use the Indian form."); }
        if (!el.state.value.trim()) { add("state", "Enter your state / province."); }
        if (!el.city.value.trim()) { add("city", "Enter your city."); }
        var pin = el.pincode.value.trim();
        if (countryIsIndia() ? !/^\d{6}$/.test(pin) : !/^[A-Z0-9][A-Z0-9 \-]{1,9}$/i.test(pin)) {
            add("pincode", countryIsIndia() ? "Enter a 6-digit PIN code." : "Enter a valid ZIP / postal code.");
        }

        if (!selectedCard()) { add("reg_cat", "Select a registration category."); }
        for (var i = 1; i <= accCount(); i++) {
            if (!$("#a" + i + "name").value.trim()) { add("a" + i + "name", "Enter the name of accompanying person #" + i + "."); }
        }
        if (el.coupon && el.coupon.value.trim() !== "" && el.couponOk.value !== "1") {
            add("coupon", "");
            couponMsg("err", "Click “Verify & Apply” for this coupon, or clear it.");
        }
        if (!$("#termsCheck").checked) { add("termsCheck", "Please accept the terms to continue."); }
        return errors;
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        var errors = validate();
        if (errors.length) {
            var first = fieldBox(errors[0].name);
            if (first) {
                first.scrollIntoView({ behavior: "smooth", block: "center" });
                var f = $("input:not([type=hidden]):not([disabled]), select, textarea", first);
                if (f && f.type !== "radio" && f.type !== "checkbox") { setTimeout(function () { f.focus({ preventScroll: true }); }, 350); }
            }
            UI.toast("Please check the form", errors.length === 1 ? (errors[0].msg || "One field needs attention.") : errors.length + " fields need attention — they are highlighted in red.", "warning");
            return;
        }
        confirmAndSubmit();
    });

    function confirmAndSubmit() {
        var c = calc();
        var line = function (l, r) { return '<div class="flex justify-between gap-3 py-1.5 border-b border-slate-100"><span class="text-slate-500">' + l + '</span><span class="font-semibold text-slate-900 text-right">' + r + "</span></div>"; };
        var mobile = "+" + el.dial.value + " " + onlyDigits(el.mobile.value).replace(/^0+/, "");
        var body =
            '<div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 flex items-center gap-3">' +
            '<div class="w-10 h-10 rounded-full bg-emerald-600 text-white flex items-center justify-center shrink-0"><i data-lucide="check" class="w-5 h-5"></i></div>' +
            '<div><p class="font-bold text-emerald-950">Please confirm your details</p><p class="text-xs text-emerald-800">' + UI.esc(CFG.confName + " • " + CFG.confWhen) + "</p></div></div>" +
            '<div class="pt-2 text-xs sm:text-sm">' +
            line("Badge Name", UI.esc(el.badge.value.trim())) +
            line("Email", UI.esc(el.email.value.trim())) +
            line("Mobile / WhatsApp", UI.esc(mobile)) +
            line("Category", UI.esc(c.card.dataset.label)) +
            line("Accompanying Persons", c.n) +
            (wsCards.length ? line("Workshops", c.wsCount ? UI.esc(selectedWorkshops().map(function (w) { return w.dataset.name; }).join(", ")) : "None") : "") +
            '<div class="flex justify-between py-2 text-base"><span class="font-bold text-slate-900">Amount to Pay</span><span class="font-display font-extrabold text-emerald-700">' + fmt(c.total) + "</span></div>" +
            (IS_USD ? '<p class="text-[11px] text-slate-500">Charged in INR: ' + fmtInr(c.totalInr) + "</p>" : "") +
            "</div>";
        var actions =
            '<button type="button" onclick="IRIA.closeModal()" class="px-4 py-2 text-sm font-semibold text-slate-600 hover:text-slate-900 rounded-xl">Edit details</button>' +
            '<button type="button" id="confirmSubmit" class="px-5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold rounded-xl transition flex items-center gap-2"><i data-lucide="lock" class="w-4 h-4"></i>Confirm &amp; Continue</button>';
        UI.openModal("Registration Summary", body, actions);
        document.getElementById("confirmSubmit").addEventListener("click", function () {
            this.disabled = true;
            this.textContent = "Please wait…";
            el.submit.disabled = true;
            HTMLFormElement.prototype.submit.call(form);
        });
    }

    // =====================================================================
    // Init
    // =====================================================================
    setVerifyPlaceholder();
    applyMemberChoice();
    if (CFG.prefilledMember && radioVal("api_member") === "Yes") {
        // Back after a server-side error: membership still verified in the session
        el.memberInput.value = CFG.prefilledMember.membership_no;
        el.memberNo.value = CFG.prefilledMember.membership_no;
        el.memberVerified.value = "1";
        setMemberStatus("ok", "Verified: " + (CFG.prefilledMember.name || "") + " (" + CFG.prefilledMember.membership_no + ")");
        el.memberBtn.innerHTML = '<i data-lucide="check" class="w-4 h-4"></i><span>Verified</span>';
        el.memberBtn.disabled = true;
    }
    if (CFG.prefilledComp && radioVal("api_member") === "PP" && el.ppVerified) {
        // Back after a server-side error: Past President email still verified in the session
        markPpVerified(CFG.prefilledComp.email, CFG.prefilledComp.name || "", CFG.prefilledComp.category);
    }
    updateCategories(false);
    if (CFG.old.reg_cat) {
        var oldCard = cards.filter(function (c) { return c.dataset.key === CFG.old.reg_cat && !c.classList.contains("hidden"); })[0];
        if (oldCard) { $("input", oldCard).checked = true; }
    }
    setAccompany(accCount());
    refreshWorkshops();
    if (!badgeEdited) { syncBadge(); } else { updatePreview(); }
    updateSummary();
    if (CFG.error) { UI.toast("Please check your details", CFG.error, "error"); }
})();
