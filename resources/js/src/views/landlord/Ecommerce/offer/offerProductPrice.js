/**
 * Offers are saved as a discount on the base price, but people type the price
 * the product should sell for. A discount of 0 means "no offer discount": the
 * product then sells for its own normal price (price_without_offer).
 */
const roundPrice = (price) => Math.round(price * 100) / 100;

const savedSellingPrice = (row) => {
    const basePrice = Number(row.base_price);
    const discountAmount = Number(row.discount_amount ?? 0);

    if (discountAmount <= 0) {
        return Number(row.price_without_offer);
    }

    const discount = row.discount_type === 'percentage' ? basePrice * discountAmount / 100 : discountAmount;

    return Math.max(0, roundPrice(basePrice - discount));
};

export const withSellingPrice = (row) => {
    const sellingPrice = savedSellingPrice(row);

    return { ...row, selling_price: sellingPrice, saved_selling_price: sellingPrice };
};

const isBlank = (row) => row.selling_price === null || String(row.selling_price).trim() === '';

const isUnchanged = (row) => !isBlank(row) && Number(row.selling_price) === row.saved_selling_price;

export const hasInvalidSellingPrice = (row) => {
    if (isUnchanged(row)) {
        return false;
    }

    const basePrice = Number(row.base_price);
    const sellingPrice = Number(row.selling_price);

    if (isBlank(row) || !(sellingPrice > 0) || sellingPrice > basePrice) {
        return true;
    }

    // Selling at the base price is a discount of 0, which would give the
    // product its own lower price instead of the one typed.
    return sellingPrice === basePrice && Number(row.price_without_offer) < basePrice;
};

/** The discount to save; rows nobody edited keep the one they had. */
export const discountOf = (row) => {
    if (isUnchanged(row)) {
        return { discount_type: row.discount_type, discount_amount: row.discount_amount ?? 0 };
    }

    return { discount_type: 'fixed', discount_amount: roundPrice(Number(row.base_price) - Number(row.selling_price)) };
};
