<?= Block::put('body') ?>
    <?= Form::open(['class' => 'd-flex flex-column h-100', 'onsubmit' => 'return false']) ?>
        <?= $this->widget->manager->render() ?>
    <?= Form::close() ?>

    <script>
        (function () {
            var origin = window.location.origin;
            var managerSelector = '[data-control="media-manager"]';

            function notify(message) {
                if (window.parent !== window) {
                    message.source = 'tiptap-media-picker';
                    window.parent.postMessage(message, origin);
                }
            }

            function selectedItems() {
                var element = document.querySelector(managerSelector);
                return element ? oc.fetchControl(element, 'media-manager').getSelectedItems() : [];
            }

            // Insert button, double click and Enter on a file, and the native crop tool
            $(document).on('popupcommand', managerSelector, function (event, command, item) {
                if (command === 'insert') {
                    notify({ command: 'insert', items: selectedItems() });
                }
                else if (command === 'insert-cropped') {
                    notify({ command: 'insert', items: [item] });
                }

                return false;
            });

            $(document).on('click', managerSelector + ' [data-dismiss="popup"]', function (event) {
                event.preventDefault();
                notify({ command: 'cancel' });
            });

            notify({ command: 'ready' });
        })();
    </script>
<?= Block::endPut() ?>
