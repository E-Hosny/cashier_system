/**
 * Client-side offer matching (mirrors OfferMatchingService).
 */

export function applyOffersToCart(offers, cartItems) {
  const sortedOffers = [...(offers || [])].sort((a, b) => (b.priority || 0) - (a.priority || 0));
  const units = expandCartUnits(cartItems);
  const applied = [];

  for (const offer of sortedOffers) {
    if ((offer.kind || 'bundle') === 'unit_price') {
      const match = tryMatchUnitPriceOffer(offer, units);
      if (!match) continue;
      match.usedKeys.forEach((key) => delete units[key]);
      applied.push(buildAppliedUnitPriceBundle(offer, match.units));
      continue;
    }

    while (true) {
      const match = tryMatchOffer(offer, units);
      if (!match) break;
      match.usedKeys.forEach((key) => delete units[key]);
      applied.push(buildAppliedBundle(offer, match.units));
    }
  }

  return {
    applied,
    remaining: collapseUnitsToCartLines(units, cartItems),
  };
}

function expandCartUnits(cartItems) {
  const units = {};
  for (const item of cartItems || []) {
    if (item.type === 'offer') continue;
    const qty = item.quantity || 1;
    for (let i = 0; i < qty; i++) {
      const key = `${item.cartItemId}#${i}`;
      units[key] = {
        cartItemId: item.cartItemId,
        product_id: item.product_id,
        category_id: item.category_id,
        size: item.size ?? null,
        name: item.name,
        price: parseFloat(item.price) || 0,
        from_fridge: !!item.from_fridge,
        fridge_unit_barcode_id: item.fridge_unit_barcode_id || null,
      };
    }
  }
  return units;
}

function componentGroupKey(unit) {
  // وحدات الباركود لا تُدمَج — كل وحدة تبقى بندًا مستقلًا بكمية 1
  if (unit.fridge_unit_barcode_id) {
    return `barcode-${unit.fridge_unit_barcode_id}`;
  }
  return `${unit.product_id}|${unit.size || ''}|${unit.from_fridge ? 1 : 0}`;
}

function tryMatchUnitPriceOffer(offer, units) {
  const minQuantity = Math.max(2, parseInt(offer.min_quantity, 10) || 2);
  const matched = [];
  const usedKeys = [];

  Object.entries(units).forEach(([key, unit]) => {
    if (lookupUnitPrice(offer, unit) == null) return;
    matched.push(unit);
    usedKeys.push(key);
  });

  if (matched.length < minQuantity) return null;
  return { units: matched, usedKeys };
}

function lookupUnitPrice(offer, unit) {
  const unitPrices = offer.unit_prices || [];
  const size = normalizeSizeKey(unit.size);

  // Product-specific prices take precedence over category prices.
  const productRow = unitPrices.find(
    (r) => r.product_id && idsEqual(r.product_id, unit.product_id) && normalizeSizeKey(r.size) === size
  );
  if (productRow) {
    return round2(parseFloat(productRow.unit_price) || 0);
  }

  if (unit.category_id) {
    const categoryRow = unitPrices.find((r) => {
      if (r.product_id) return false;
      const rowCategoryId = r.category_id || offer.category_id;
      if (!idsEqual(rowCategoryId, unit.category_id)) return false;
      return normalizeSizeKey(r.size) === size;
    });
    if (categoryRow) {
      return round2(parseFloat(categoryRow.unit_price) || 0);
    }
  }

  return null;
}

function tryMatchOffer(offer, units) {
  const usedKeys = [];
  const matchedUnits = [];
  const rules = [...(offer.rules || [])].sort((a, b) => a.slot_index - b.slot_index);

  for (const rule of rules) {
    const picked = pickForRule(rule, units, usedKeys);
    if (!picked) return null;
    Object.entries(picked).forEach(([key, unit]) => {
      usedKeys.push(key);
      matchedUnits.push(unit);
    });
  }

  return { units: matchedUnits, usedKeys };
}

function idsEqual(a, b) {
  const na = Number(a);
  const nb = Number(b);
  return Number.isFinite(na) && Number.isFinite(nb) && na === nb;
}

function sizeMatches(actual, required) {
  const need = required == null ? '' : String(required).trim();
  if (!need) return true;
  const got = actual == null ? '' : String(actual).trim();
  return got === need;
}

function normalizeSizeKey(size) {
  if (size == null || size === '') return '';
  return String(size).trim();
}

function round2(n) {
  return Math.round(n * 100) / 100;
}

function pickForRule(rule, units, usedKeys) {
  const picked = {};
  const usedSet = new Set(usedKeys);

  if (rule.rule_type === 'fixed_products') {
    for (const ruleProduct of rule.products || []) {
      const need = ruleProduct.quantity || 1;
      for (let i = 0; i < need; i++) {
        const foundKey = Object.keys(units).find((key) => {
          if (usedSet.has(key)) return false;
          const unit = units[key];
          if (!idsEqual(unit.product_id, ruleProduct.product_id)) return false;
          return sizeMatches(unit.size, ruleProduct.size);
        });
        if (!foundKey) return null;
        picked[foundKey] = units[foundKey];
        usedSet.add(foundKey);
      }
    }
    return picked;
  }

  if (rule.rule_type === 'category_pick') {
    const need = rule.quantity || 1;
    const categoryId = rule.category_id;
    const requiredSize = rule.size || null;
    for (let i = 0; i < need; i++) {
      const foundKey = Object.keys(units).find((key) => {
        if (usedSet.has(key)) return false;
        const unit = units[key];
        if (!idsEqual(unit.category_id, categoryId)) return false;
        return sizeMatches(unit.size, requiredSize);
      });
      if (!foundKey) return null;
      picked[foundKey] = units[foundKey];
      usedSet.add(foundKey);
    }
    return picked;
  }

  if (rule.rule_type === 'product_pick') {
    const need = rule.quantity || 1;
    const allowedProducts = (rule.products || []).map((p) => ({
      product_id: p.product_id,
      size: p.size || null,
    }));
    for (let i = 0; i < need; i++) {
      const foundKey = Object.keys(units).find((key) => {
        if (usedSet.has(key)) return false;
        const unit = units[key];
        return allowedProducts.some((allowed) => {
          if (!idsEqual(unit.product_id, allowed.product_id)) return false;
          return sizeMatches(unit.size, allowed.size);
        });
      });
      if (!foundKey) return null;
      picked[foundKey] = units[foundKey];
      usedSet.add(foundKey);
    }
    return picked;
  }

  return null;
}

function collapseUnitsToCartLines(units, originalCart) {
  const counts = {};
  Object.values(units).forEach((unit) => {
    const id = unit.cartItemId;
    counts[id] = (counts[id] || 0) + 1;
  });

  const originalById = Object.fromEntries(
    (originalCart || []).map((item) => [item.cartItemId, item])
  );

  return Object.entries(counts)
    .map(([cartItemId, qty]) => {
      const base = originalById[cartItemId];
      if (!base) return null;
      return { ...base, quantity: qty };
    })
    .filter(Boolean);
}

function buildAppliedBundle(offer, units) {
  const grouped = {};
  units.forEach((unit) => {
    const key = componentGroupKey(unit);
    if (!grouped[key]) {
      grouped[key] = {
        product_id: unit.product_id,
        product_name: unit.name,
        size: unit.size,
        quantity: 0,
        unit_price: unit.price,
        from_fridge: !!unit.from_fridge,
        fridge_unit_barcode_id: unit.fridge_unit_barcode_id || null,
      };
    }
    grouped[key].quantity += 1;
  });

  const components = Object.values(grouped);
  const originalTotal = components.reduce((sum, c) => sum + c.unit_price * c.quantity, 0);

  return {
    cartItemId: `offer-${offer.id}-${crypto.randomUUID()}`,
    type: 'offer',
    offer_id: offer.id,
    name: `🎁 ${offer.name}`,
    price: parseFloat(offer.offer_price) || 0,
    quantity: 1,
    original_total: round2(originalTotal),
    savings: round2(Math.max(0, originalTotal - (parseFloat(offer.offer_price) || 0))),
    components,
  };
}

function buildAppliedUnitPriceBundle(offer, units) {
  const grouped = {};
  let offerTotal = 0;
  let originalTotal = 0;

  units.forEach((unit) => {
    const offerUnitPrice = lookupUnitPrice(offer, unit);
    if (offerUnitPrice == null) return;
    const key = componentGroupKey(unit);
    if (!grouped[key]) {
      grouped[key] = {
        product_id: unit.product_id,
        product_name: unit.name,
        size: unit.size,
        quantity: 0,
        unit_price: unit.price,
        offer_unit_price: offerUnitPrice,
        from_fridge: !!unit.from_fridge,
        fridge_unit_barcode_id: unit.fridge_unit_barcode_id || null,
      };
    }
    grouped[key].quantity += 1;
    offerTotal += offerUnitPrice;
    originalTotal += unit.price;
  });

  return {
    cartItemId: `offer-${offer.id}-${crypto.randomUUID()}`,
    type: 'offer',
    offer_kind: 'unit_price',
    offer_id: offer.id,
    name: `🎁 ${offer.name}`,
    price: round2(offerTotal),
    quantity: 1,
    original_total: round2(originalTotal),
    savings: round2(Math.max(0, originalTotal - offerTotal)),
    components: Object.values(grouped),
  };
}

export function describeOfferRules(offer) {
  if ((offer.kind || 'bundle') === 'unit_price') {
    const minQty = offer.min_quantity || 2;
    const productCount = new Set((offer.unit_prices || []).map((r) => r.product_id).filter(Boolean)).size;
    const categoryCount = new Set(
      (offer.unit_prices || [])
        .filter((r) => !r.product_id)
        .map((r) => r.category_id || offer.category_id)
        .filter(Boolean)
    ).size;
    const parts = [];
    if (productCount > 0) parts.push(`${productCount} منتج`);
    if (categoryCount > 0) parts.push(`${categoryCount} فئة`);
    const scope = parts.length ? parts.join(' + ') : 'نطاق محدد';
    return `سعر مخفّض (${scope}) من ${minQty} قطع فأكثر`;
  }

  return (offer.rules || [])
    .map((rule) => {
      if (rule.rule_type === 'fixed_products') {
        return (rule.products || [])
          .map((p) => `${p.quantity || 1}× منتج #${p.product_id}`)
          .join(' + ');
      }
      if (rule.rule_type === 'category_pick') {
        return `${rule.quantity} من الفئة #${rule.category_id}`;
      }
      if (rule.rule_type === 'product_pick') {
        return `${rule.quantity} من (${(rule.products || []).length} منتج)`;
      }
      return '';
    })
    .filter(Boolean)
    .join(' + ');
}
