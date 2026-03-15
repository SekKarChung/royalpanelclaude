                                                                                    <?php
                                                                                    $fixed = $_POST["fixed"];
                                                                                $percent = $_POST["percent"];
                                                                                $rate = $_POST["rate"];
                                                                                $total = $rate;
                                                                                if (is_numeric($percent) && 0 < $percent) {
                                                                                    $total = $total + $rate * $percent / 100;
                                                                                }
                                                                                if (is_numeric($fixed) && 0 < $fixed) {
                                                                                    $total = $total + $fixed;
                                                                                }
                                                                                echo $total;