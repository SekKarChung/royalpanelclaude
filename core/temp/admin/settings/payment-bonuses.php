<div class="col-md-8">
    <?php if( $success ): ?>
        <div class="alert alert-success "><?php echo htmlspecialchars($successText); ?></div>
    <?php endif; ?>
    <?php if( $error ): ?>
        <div class="alert alert-danger "><?php echo htmlspecialchars($errorText); ?></div>
    <?php endif; ?>

    <div class="settings-header__table">
        <button type="button" class="btn btn-default m-b"
            data-toggle="modal" data-target="#modalDiv"
            data-action="new_paymentbonus">
            Add New Payment Bonus
        </button>
    </div>

    <table class="table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Minimum Payment</th>
                <th>Payment Method</th>
                <th>Bonus Amount</th>
                <th>Type</th>
                <th></th>
            </tr>
        </thead>
        <tbody class="methods-sortable">
            <?php if(empty($bonusList)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted">
                        <i class="fa fa-gift" style="font-size:24px;display:block;margin-bottom:10px;"></i>
                        No payment bonuses configured.<br>
                        <small>Click "Add New Payment Bonus" to create your first bonus rule.</small>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach($bonusList as $bonus): ?>
                    <tr>
                        <td><?php echo (int)$bonus["bonus_id"]; ?></td>
                        <td><?php echo htmlspecialchars($bonus["bonus_from"]); ?></td>
                        <td><?php echo htmlspecialchars($bonus["method_name"]); ?></td>
                        <td>
                            <?php
                            $bonusType = (int)$bonus["bonus_type"];
                            if($bonusType === 1) {
                                echo htmlspecialchars($bonus["bonus_amount"]);
                            } else {
                                echo htmlspecialchars($bonus["bonus_amount"]) . '%';
                            }
                            ?>
                        </td>
                        <td>
                            <?php
                            if($bonusType === 1) {
                                echo '<span class="label label-default">Fixed</span>';
                            } else {
                                echo '<span class="label label-success">Percentage</span>';
                            }
                            ?>
                        </td>
                        <td class="p-r">
                            <button type="button"
                                class="btn btn-default btn-xs pull-right edit-payment-method"
                                data-toggle="modal"
                                data-target="#modalDiv"
                                data-action="edit_paymentbonus"
                                data-id="<?php echo (int)$bonus["bonus_id"]; ?>">
                                Edit
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
