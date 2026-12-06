-- DADOS DEMONSTRATIVOS (iguais a bin/install.php --demo): nomes, durações e preços PROVISÓRIOS.
-- Correr UMA vez, depois de schema.sql, só se a tabela de serviços estiver vazia.
do $$
declare ids bigint[] := '{}'; sid bigint; i int; j int;
  svc text[][] := array[
    ['Corte de cabelo', 'Corte à tesoura e/ou máquina, lavagem e finalização.', '30', '1500', '0', '1'],
    ['Barba', 'Aparar e desenhar a barba, toalha quente e acabamento à navalha.', '20', '1000', '0', '1'],
    ['Corte e barba', 'Os dois serviços numa só marcação.', '50', '2300', '0', '1'],
    ['Corte com máquina (um pente)', 'Corte rápido com máquina e acabamento do contorno.', '20', '1000', '0', '0'],
    ['Corte júnior', 'Para clientes até aos 12 anos.', '30', '1200', '0', '1'],
    ['Desenho de contorno', 'Acerto do contorno do cabelo e da nuca entre cortes.', '15', '500', '0', '0'],
    ['Coloração de barba', 'Uniformização da cor da barba. Preço final depende do caso.', '30', '1500', '1', '0']];
begin
  if exists (select 1 from public.services) then
    raise notice 'Já existem serviços: dados demonstrativos não inseridos.';
    return;
  end if;
  for i in 1..array_length(svc, 1) loop
    insert into public.services (name, description, duration_min, price_cents, price_from, is_featured, is_placeholder, sort_order)
    values (svc[i][1], svc[i][2], svc[i][3]::int, svc[i][4]::int, svc[i][5] = '1', svc[i][6] = '1', true, i * 10)
    returning id into sid;
    ids := ids || sid;
  end loop;
  for i in 1..2 loop
    insert into public.staff (name, role_title, is_placeholder, sort_order)
    values ('Profissional ' || i, 'Barbeiro (exemplo)', true, i * 10) returning id into sid;
    for j in 1..array_length(ids, 1) loop
      -- o "Profissional 2" de exemplo não faz coloração, para demonstrar a filtragem
      continue when i = 2 and j = 7;
      insert into public.staff_services (staff_id, service_id) values (sid, ids[j]);
    end loop;
  end loop;
  -- Horário DEMONSTRATIVO: terça a sábado, com pausa de almoço (ter–sex)
  update public.business_hours set is_open = weekday between 2 and 6,
    opens_at = case weekday when 6 then '09:00'::time else '09:30'::time end,
    closes_at = case weekday when 5 then '20:00'::time when 6 then '17:00'::time when 7 then '13:00'::time else '19:00'::time end;
  insert into public.breaks (weekday, starts_at, ends_at, label)
  select g, '13:00', '14:00', 'Almoço' from generate_series(2, 5) g;
end $$;
