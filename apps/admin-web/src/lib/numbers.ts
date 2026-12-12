/**
 * Formatting for the exact decimals the inventory API speaks.
 *
 * `money()` cannot do this job and should not be stretched to. It takes a
 * `number` and `Math.round`s it, which is right for đồng - VND has no minor
 * unit - and wrong for everything here: a quantity of 0,25 kg rounds to 0, and
 * a unit cost of 42857,142857đ/kg rounds to a figure that is off by a fraction
 * on every gram issued from the shelf.
 *
 * So these functions take the API's **decimal strings** and never parse them
 * into a float. Grouping is built by hand for the same reason `money()` does
 * it: these screens are pre-rendered and hydrated, and any difference between
 * two ICU data sets would surface as a hydration mismatch.
 *
 * Display only. The authoritative values stay strings all the way from
 * PostgreSQL NUMERIC to the DOM.
 */

/** Groups the integer part with dots: "1234567" -> "1.234.567". */
function groupThousands(digits: string): string {
  return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/**
 * Splits a decimal string into its parts without arithmetic.
 *
 * Deliberately string surgery rather than `Number()`: the whole point is that
 * these values may not survive a round trip through a float.
 */
function parts(value: string): { sign: string; whole: string; fraction: string } {
  const trimmed = value.trim();
  const sign = trimmed.startsWith('-') ? '-' : '';
  const unsigned = sign === '-' ? trimmed.slice(1) : trimmed;
  const [whole = '0', fraction = ''] = unsigned.split('.');

  return { sign, whole, fraction };
}

/** Drops trailing zeros from a fractional part, and the point if nothing is left. */
function trimFraction(fraction: string): string {
  const trimmed = fraction.replace(/0+$/, '');

  return trimmed === '' ? '' : ',' + trimmed;
}

/**
 * A quantity as a shop would write it: "5.000", "0,25", "-250,5".
 *
 * Trailing zeros go, because the API sends NUMERIC(18,4) padded to four
 * places and "5.000,0000 g" reads as precision nobody measured.
 */
export function quantity(value: string): string {
  const { sign, whole, fraction } = parts(value);

  return sign + groupThousands(whole) + trimFraction(fraction);
}

/** A quantity with its unit: "5.000 g", "0,25 kg". */
export function quantityWithUnit(value: string, unitCode: string): string {
  return `${quantity(value)} ${unitCode}`;
}

/**
 * A unit cost: "107đ/g", "42.857,142857đ/kg".
 *
 * The decimals are kept rather than rounded away. They are the difference
 * between a cost that reconciles and one that drifts, and hiding them on
 * screen while storing them in the database would make the two disagree to
 * anyone checking by hand.
 */
export function unitCost(value: string, unitCode: string): string {
  const { sign, whole, fraction } = parts(value);

  return `${sign}${groupThousands(whole)}${trimFraction(fraction)}đ/${unitCode}`;
}

/**
 * Whole đồng that arrived as a string.
 *
 * The API sends money as a decimal string precisely so a 64-bit amount
 * survives JSON, so parsing it to a number to hand to `money()` would undo
 * that on the last step.
 */
export function moneyFromString(value: string): string {
  const { sign, whole } = parts(value);

  return sign + groupThousands(whole) + 'đ';
}
