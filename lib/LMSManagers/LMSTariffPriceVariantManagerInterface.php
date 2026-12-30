<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

interface LMSTariffPriceVariantManagerInterface
{
    public function addTariffPriceVariant($params);

    public function updateTariffPriceVariant($params);

    public function delTariffPriceVariant($tariff_price_variant_id);

    public function getTariffPriceVariant($tariff_price_variant_id);

    public function getTariffPriceVariantByQuantityThreshold($tariff_id, $quantity);

    public function getTariffPriceVariants($tariff_id);

    public function checkTariffQuantityThresholdExists($tariff_id, $quantity_threshold);

    public function recalculateTariffPriceVariants($tariff, $calculation_method);
}
